<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Modules\Inf\Domain\Models\DevelopmentReportRating;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Authorization\PermissionDecision;
use App\Support\I18n\TranslationsValidator;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/api.md §3.1, funcional.md §13.4.2 punto 6 (1.18-c, `REQ-INF-002`): indicadores de desarrollo. No son datos
 * personales: se leen con cualquier ámbito y **no** se auditan como lectura; escribirlos exige ámbito `todos`
 * (`permisos.md §2`). El texto de un indicador valorado en un informe que no es borrador no cambia.
 *
 * Bloqueos: curso (`FOR SHARE`) → indicador (`FOR UPDATE`; quien valora lo toma `FOR SHARE`).
 */
final class DevelopmentIndicatorService
{
    /** Máximo por idioma; se repite como `CHECK` en la base de datos (§13.4.2 punto 12). */
    public const TEXT_MAX = 500;

    public function __construct(
        private readonly InfYears $years,
        private readonly TranslationsValidator $translations,
        private readonly DevelopmentReportReader $reports,
    ) {}

    /** @return list<DevelopmentIndicator> por área (en el orden de `RN-INF-41`) y posición */
    public function list(AcademicYearSummary $year, ?string $band, ?string $area): array
    {
        $rows = DevelopmentIndicator::query()->where('academic_year_id', $year->id)
            ->when($band !== null, static fn ($q) => $q->where('age_band', $band))
            ->when($area !== null, static fn ($q) => $q->where('area', $area))
            ->orderBy('position')->orderBy('id')->get()->all();
        usort($rows, static fn (DevelopmentIndicator $a, DevelopmentIndicator $b): int => [array_search($a->area, DevelopmentIndicator::AREAS, true), $a->position, (int) $a->id]
            <=> [array_search($b->area, DevelopmentIndicator::AREAS, true), $b->position, (int) $b->id]);

        return $rows;
    }

    /**
     * @param  array{academic_year: string, area: string, age_band: string, position: int, text: mixed}  $input
     */
    public function create(array $input, User $actor, PermissionDecision $decision): DevelopmentIndicator
    {
        $this->assertUnrestricted($decision);

        return DB::transaction(function () use ($input, $actor): DevelopmentIndicator {
            $year = $this->years->fromBody($input['academic_year'], $actor)
                ?? throw InfErrors::invalid('academic_year', 'inf.validation.academic_year_not_found');
            $this->years->lockForShare($year->id);

            $errors = new ValidationErrorBag;

            if ($input['text'] === null) {
                $errors->add('text', 'inf.validation.text_required', 'inf.validation.text_required');
            }

            $text = $input['text'] === null ? null : $this->translations->validateForCreate($input['text'], 'text', $errors, self::TEXT_MAX);
            $errors->throwIfAny();

            return DevelopmentIndicator::create([
                'academic_year_id' => $year->id,
                'area' => $input['area'],
                'age_band' => $input['age_band'],
                'text_translations' => $text,
                'position' => $input['position'],
            ]);
        });
    }

    /**
     * @param  array{text?: mixed, position?: int}  $input  solo las claves presentes; `text` por fusión (`ADR-062`)
     */
    public function update(string $publicId, array $input, User $actor, PermissionDecision $decision): DevelopmentIndicator
    {
        $this->assertUnrestricted($decision);
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $input): DevelopmentIndicator {
            $row = $this->lock($found);

            if (array_key_exists('text', $input)) {
                $errors = new ValidationErrorBag;
                $text = $this->translations->validateForPatch($input['text'], (array) $row->text_translations, 'text', $errors, self::TEXT_MAX);
                $errors->throwIfAny();

                // Sin orden de claves: `jsonb` no lo conserva.
                if ($text != $row->text_translations) {
                    if ($this->reports->anyBeyondDraft($this->reportIdsRating($row))) {
                        throw InfErrors::conflict('inf.conflict.indicator_in_use');
                    }

                    $row->text_translations = $text;
                }
            }

            if (array_key_exists('position', $input)) {
                $row->position = $input['position'];
            }

            $row->save();

            return $row;
        });
    }

    public function delete(string $publicId, User $actor, PermissionDecision $decision): void
    {
        $this->assertUnrestricted($decision);
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $row = $this->lock($found);

            if ($this->reportIdsRating($row) !== []) {
                throw InfErrors::conflict('inf.conflict.indicator_in_use');
            }

            $row->delete();
        });
    }

    public function find(string $publicId, User $actor): DevelopmentIndicator
    {
        $row = DevelopmentIndicator::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $row->academic_year_id, $actor);

        return $row;
    }

    private function lock(DevelopmentIndicator $found): DevelopmentIndicator
    {
        $this->years->lockForShare((int) $found->academic_year_id);

        return DevelopmentIndicator::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return list<int> informes con una valoración viva de ese indicador */
    private function reportIdsRating(DevelopmentIndicator $row): array
    {
        return array_values(array_map('intval', DevelopmentReportRating::query()->where('indicator_id', $row->id)->distinct()->pluck('report_id')->all()));
    }

    private function assertUnrestricted(PermissionDecision $decision): void
    {
        if (! $decision->isUnrestricted()) {
            throw ApiException::forbidden();
        }
    }
}
