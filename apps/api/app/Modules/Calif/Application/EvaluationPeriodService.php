<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md §4.1, §5.2 (`RN-CALIF-10` a `-13`), 1.16-a: períodos de evaluación de una etapa.
 *
 * Bloqueos, en este orden: curso → etapa → período lectivo (todos `FOR SHARE`), el mismo de `acad`. El del período
 * cierra la carrera con su borrado (`RN-CALIF-14`: allí se bloquea `FOR UPDATE` antes de los vetos). La unicidad la garantiza además el
 * índice parcial: una carrera es `422 evaluation_period_exists`, nunca `500` (`CA-CALIF-003`).
 */
final class EvaluationPeriodService
{
    public function __construct(
        private readonly CalifYears $years,
        private readonly EducationLevelDirectory $levels,
        private readonly AcademicPeriodDirectory $academicPeriods,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly TranslationsValidator $translations,
        private readonly GroupEvaluationService $groupEvaluations,
    ) {}

    public function find(string $publicId, User $actor): EvaluationPeriod
    {
        $period = EvaluationPeriod::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $period->academic_year_id, $actor);

        return $period;
    }

    /**
     * @param  array{education_level: string, kind: string, academic_period: ?string, name_translations: array<string, string>, position: ?int}  $input
     */
    public function create(array $input, User $actor): EvaluationPeriod
    {
        try {
            return DB::transaction(function () use ($input, $actor): EvaluationPeriod {
                $notFound = fn (string $field): ApiException => CalifErrors::invalid($field, 'calif.validation.parent_not_found');

                $level = $this->levels->findByPublicId($input['education_level']);

                if ($level === null || ! $this->years->isReadable($level->academicYearId, $actor)) {
                    throw $notFound('education_level');
                }

                $this->sharedLock->lockForShareById($level->academicYearId) ?? throw $notFound('education_level');
                // La etapa antes que cualquier otra fila de `acad` (su orden): sin esto, interbloqueo con su borrado.
                $this->levels->lockAliveForShare($level->id) ?? throw $notFound('education_level');

                $academicPeriodId = null;

                if ($input['academic_period'] !== null) {
                    $found = $this->academicPeriods->findByPublicId($input['academic_period']);

                    if ($found === null || ! $this->years->isReadable($found->academicYearId, $actor)) {
                        throw $notFound('academic_period');
                    }

                    // `RN-CALIF-10`: el período lectivo es de la misma etapa (CA-CALIF-002).
                    if ($found->educationLevelId !== $level->id) {
                        throw CalifErrors::invalid('academic_period', 'calif.validation.academic_period_required');
                    }

                    $this->academicPeriods->lockAliveForShare($found->id) ?? throw $notFound('academic_period');
                    $academicPeriodId = $found->id;
                }

                $taken = EvaluationPeriod::query()
                    ->when(
                        $academicPeriodId !== null,
                        fn ($q) => $q->where('academic_period_id', $academicPeriodId),
                        fn ($q) => $q->where('education_level_id', $level->id)->where('kind', $input['kind']),
                    )
                    ->exists();

                if ($taken) {
                    throw CalifErrors::invalid('kind', 'calif.validation.evaluation_period_exists');
                }

                return EvaluationPeriod::create([
                    'academic_year_id' => $level->academicYearId,
                    'education_level_id' => $level->id,
                    'kind' => $input['kind'],
                    'academic_period_id' => $academicPeriodId,
                    'name_translations' => $input['name_translations'],
                    'position' => $input['position'] ?? ((int) EvaluationPeriod::query()->where('education_level_id', $level->id)->max('position')) + 1,
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw CalifErrors::invalid('kind', 'calif.validation.evaluation_period_exists');
            }

            throw $e;
        }
    }

    /**
     * @param  array{name_translations?: mixed, position?: int}  $input  solo las claves presentes en el `PATCH`
     */
    public function update(string $publicId, array $input, User $actor): EvaluationPeriod
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $input): EvaluationPeriod {
            $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();
            $period = EvaluationPeriod::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();
            $changes = [];

            if (array_key_exists('position', $input)) {
                $changes['position'] = $input['position'];
            }

            if (array_key_exists('name_translations', $input)) {
                $errors = new ValidationErrorBag;
                $merged = $this->translations->validateForPatch($input['name_translations'], $period->name_translations, 'name_translations', $errors, CalifInput::MAX_NAME_LENGTH);
                $errors->throwIfAny();

                // Mismo contenido en otro orden de claves (`jsonb`) no es un cambio: ni escribe ni audita.
                if ($merged !== null && $merged != $period->name_translations) {
                    $changes['name_translations'] = $merged;
                }
            }

            $period->fill($changes)->save();

            return $period;
        });
    }

    /** `RN-CALIF-13`: `FOR UPDATE` del período (la apertura lo pide también) y veto por evaluaciones de grupo vivas. */
    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $period = EvaluationPeriod::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($this->groupEvaluations->liveCountOfPeriod((int) $period->id) > 0) {
                throw CalifErrors::hasDependents(['group_evaluations']);
            }

            $period->delete();
        });
    }
}
