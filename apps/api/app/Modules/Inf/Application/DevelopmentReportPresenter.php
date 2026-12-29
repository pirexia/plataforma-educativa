<?php

namespace App\Modules\Inf\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Support\I18n\TranslationResolver;
use Carbon\CarbonImmutable;

/**
 * REQ-INF/api.md §3.2 (1.18-c, `REQ-INF-002`): forma del informe. Solo `public_id`; textos en el idioma de quien llama con
 * el respaldo de `ADR-062`. **Ningún campo numérico de calificación** (`RN-INF-40`): la valoración es una etiqueta. No
 * autoriza ni audita: lo hace quien llama.
 */
final class DevelopmentReportPresenter
{
    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly UserDirectory $users,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearDirectory $years,
        private readonly AcademicPeriodDirectory $periods,
        private readonly GradingScaleDirectory $scales,
        private readonly TenantSettingsReader $settings,
        private readonly DevelopmentReportReader $reader,
    ) {}

    /**
     * Filas del listado, en el orden recibido, sin contenido de la evaluación.
     *
     * `returned` (devuelto y aún sin reenviar) solo va en las filas de los grupos que el actor alcanza como personal;
     * `$staffGroups` null es el centro entero.
     *
     * @param  list<DevelopmentReport>  $reports
     * @param  list<int>|null  $staffGroups
     * @return list<array<string, mixed>>
     */
    public function summaries(array $reports, ?array $staffGroups): array
    {
        [$students, $names] = $this->students($reports);

        return array_map(function (DevelopmentReport $report) use ($students, $names, $staffGroups): array {
            $student = $students[(int) $report->enrollment_id] ?? null;

            return $this->header($report, $student, $student === null ? '' : ($names[$student->studentPersonId]->displayName ?? ''))
                + ['published_at' => $report->published_at]
                + ($staffGroups === null || in_array((int) $report->group_id, $staffGroups, true)
                    ? ['returned' => $report->status === DevelopmentReport::STATUS_DRAFT && $report->return_reason !== null]
                    : []);
        }, $reports);
    }

    /**
     * Detalle. En `borrador` salen todos los indicadores del tramo; después, solo los valorados (§13.4.2 punto 6).
     * `return_reason`, `validation_excluded` y `versions` son solo del personal; `validation_excluded` dice si **quien
     * llama** no puede validarlo, sin decir quién lo editó.
     *
     * @param  list<DevelopmentReport>  $versions  todas las versiones vivas, solo para personal
     * @return array<string, mixed>
     */
    public function detail(DevelopmentReport $report, bool $staff, int $actorId, array $versions = []): array
    {
        [$students, $names] = $this->students([$report]);
        $student = $students[(int) $report->enrollment_id] ?? null;
        $scale = $this->scales->findById((int) $report->grading_scale_id);
        $values = [];

        foreach ($scale->values ?? [] as $value) {
            $values[$value->id] = ['public_id' => $value->publicId, 'label' => $this->text($value->labelTranslations)];
        }

        $ratings = $report->ratings()->get()->pluck('scale_value_id', 'indicator_id')->all();
        $notes = $report->areaNotes()->get()->pluck('observation', 'area')->all();
        $band = InfantGroup::query()->where('group_id', $report->group_id)->first()?->age_band;
        $indicators = DevelopmentIndicator::query()->where('academic_year_id', $report->academic_year_id)
            ->when(
                $report->status === DevelopmentReport::STATUS_DRAFT,
                static fn ($q) => $q->where(static fn ($w) => $w->where('age_band', $band)->orWhereIn('id', array_keys($ratings))),
                static fn ($q) => $q->whereIn('id', array_keys($ratings)),
            )
            ->orderBy('position')->orderBy('id')->get();
        $refs = $this->users->refsByIds(array_values(array_unique(array_filter([
            (int) $report->authored_by, (int) $report->validated_by, (int) $report->published_by,
        ]))));
        $user = static fn (?int $id): ?array => $id === null || ! isset($refs[$id]) ? null
            : ['public_id' => $refs[$id]->publicId, 'display_name' => $refs[$id]->displayName];
        $link = static fn (?DevelopmentReport $r): ?array => $r === null ? null : ['public_id' => $r->public_id, 'version' => $r->version];
        $byId = collect($versions)->keyBy('id');
        $supersedes = $report->supersedes_id === null ? null : ($byId->get($report->supersedes_id)
            ?? $this->reader->versionLink($report->supersedes_id));
        $successor = collect($versions)->first(static fn (DevelopmentReport $r): bool => $r->supersedes_id === (int) $report->id
            && in_array($r->status, [DevelopmentReport::STATUS_PUBLISHED, DevelopmentReport::STATUS_SUPERSEDED], true));

        $detail = $this->header($report, $student, $student === null ? '' : ($names[$student->studentPersonId]->displayName ?? '')) + [
            'enrollment' => $student === null ? null : ['public_id' => $student->publicId],
            'age_band' => $band,
            'scale' => $scale === null ? null : ['public_id' => $scale->publicId, 'values' => array_values($values)],
            'areas' => array_map(function (string $area) use ($indicators, $ratings, $values, $notes): array {
                return [
                    'area' => $area,
                    'label' => __("inf.areas.{$area}"),
                    'observation' => $notes[$area] ?? null,
                    'ratings' => $indicators->where('area', $area)->values()->map(fn (DevelopmentIndicator $i): array => [
                        'indicator' => ['public_id' => $i->public_id, 'text' => $this->text((array) $i->text_translations)],
                        'scale_value' => isset($ratings[$i->id]) ? ($values[$ratings[$i->id]] ?? null) : null,
                    ])->all(),
                ];
            }, DevelopmentIndicator::AREAS),
            'global_comment' => $report->global_comment,
            'authored_by' => $user($report->authored_by),
            'submitted_at' => $report->submitted_at,
            'validated_by' => $user($report->validated_by),
            'validated_at' => $report->validated_at,
            'published_by' => $user($report->published_by),
            'published_at' => $report->published_at,
            'supersedes' => $link($supersedes),
            'superseded_by' => $link($successor),
            'created_at' => $report->created_at,
            'updated_at' => $report->updated_at,
        ];

        return ! $staff ? $detail : $detail + [
            'return_reason' => $report->return_reason,
            'validation_excluded' => $report->excludesFromValidation($actorId),
            'versions' => array_map(static fn (DevelopmentReport $r): array => [
                'public_id' => $r->public_id, 'version' => $r->version, 'status' => $r->status, 'published_at' => $r->published_at,
            ], $versions === [] ? [$report] : $versions),
        ];
    }

    /** @return array<string, mixed> */
    private function header(DevelopmentReport $report, ?EnrollmentDayEntry $student, string $name): array
    {
        $group = $this->groups->findById((int) $report->group_id);
        $period = $report->academic_period_id === null ? null : $this->periods->findById((int) $report->academic_period_id);

        return [
            'public_id' => $report->public_id,
            'academic_year' => $this->years->findById((int) $report->academic_year_id)?->publicId,
            'kind' => $report->kind,
            'period' => $period === null ? null : ['public_id' => $period->publicId, 'name' => $this->text($period->nameTranslations)],
            'version' => $report->version,
            'status' => $report->status,
            'group' => $group === null ? null : ['public_id' => $group->publicId, 'name' => $group->name],
            'student' => $student === null ? null : ['public_id' => $student->studentPublicId, 'display_name' => $name],
        ];
    }

    /** @param  array<string, string>  $translations */
    private function text(array $translations): string
    {
        $locale = array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true);

        return TranslationResolver::text($translations, is_string($locale) ? $locale : null, $this->settings->defaultLocale());
    }

    /**
     * Persona y ficha no dependen de la fecha: vale cualquiera.
     *
     * @param  list<DevelopmentReport>  $reports
     * @return array{0: array<int, EnrollmentDayEntry>, 1: array<int, mixed>} por id de matrícula y nombres por id de persona
     */
    private function students(array $reports): array
    {
        $enrollments = $reports === [] ? [] : $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (DevelopmentReport $r): int => (int) $r->enrollment_id, $reports))));
        $publicIds = array_values(array_map(static fn ($e): string => $e->publicId, $enrollments));
        $students = [];

        foreach ($publicIds === [] ? [] : $this->roster->dayEntriesByPublicIds($publicIds, CarbonImmutable::today()) as $entry) {
            $students[$entry->enrollmentId] = $entry;
        }

        return [$students, $this->people->refsByIds(array_values(array_map(static fn (EnrollmentDayEntry $s): int => $s->studentPersonId, $students)))];
    }
}
