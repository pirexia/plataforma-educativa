<?php

namespace App\Modules\Inf\Application;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\AdaptationPlanDay;
use Carbon\CarbonImmutable;

/**
 * REQ-INF/api.md §4, funcional.md §13.5.2 punto 6 (1.18-d, `REQ-INF-004`): forma del plan y de sus días. Solo `public_id`;
 * nombres por `PersonDirectory`. El listado no lleva notas, días ni evolución. No autoriza ni audita: lo hace quien llama.
 */
final class AdaptationPlanPresenter
{
    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearDirectory $years,
    ) {}

    /**
     * Detalle (personal y familia).
     *
     * @return array<string, mixed>
     */
    public function detail(AdaptationPlan $plan): array
    {
        [$students, $names] = $this->students([$plan]);
        $student = $students[(int) $plan->enrollment_id] ?? null;

        return $this->header($plan, $student, $student === null ? '' : ($names[$student->studentPersonId]->displayName ?? '')) + [
            'enrollment' => $student === null ? null : ['public_id' => $student->publicId],
            'notes' => $plan->notes,
            'days' => $plan->days->sortBy(static fn (AdaptationPlanDay $d): string => $d->plan_date->format('Y-m-d'))
                ->map(fn (AdaptationPlanDay $d): array => $this->day($d))->values()->all(),
            'created_at' => $plan->created_at,
            'updated_at' => $plan->updated_at,
        ];
    }

    /**
     * Filas del listado, en el orden recibido.
     *
     * @param  list<AdaptationPlan>  $plans
     * @return list<array<string, mixed>>
     */
    public function summaries(array $plans): array
    {
        [$students, $names] = $this->students($plans);

        return array_map(function (AdaptationPlan $plan) use ($students, $names): array {
            $student = $students[(int) $plan->enrollment_id] ?? null;
            $dates = $plan->days->map(static fn (AdaptationPlanDay $d): string => $d->plan_date->format('Y-m-d'))->sort()->values();

            return $this->header($plan, $student, $student === null ? '' : ($names[$student->studentPersonId]->displayName ?? '')) + [
                'first_date' => $dates->first(),
                'last_date' => $dates->last(),
            ];
        }, $plans);
    }

    /** @return array<string, mixed> */
    public function day(AdaptationPlanDay $day): array
    {
        return [
            'public_id' => $day->public_id,
            'plan_date' => $day->plan_date->format('Y-m-d'),
            'planned_entry' => substr((string) $day->planned_entry, 0, 5),
            'planned_exit' => substr((string) $day->planned_exit, 0, 5),
            'evolution' => $day->evolution,
            'evolution_recorded_at' => $day->evolution_recorded_at,
        ];
    }

    /** @return array<string, mixed> */
    private function header(AdaptationPlan $plan, ?EnrollmentDayEntry $student, string $name): array
    {
        $group = $this->groups->findById((int) $plan->group_id);

        return [
            'public_id' => $plan->public_id,
            'academic_year' => $this->years->findById((int) $plan->academic_year_id)?->publicId,
            'group' => $group === null ? null : ['public_id' => $group->publicId, 'name' => $group->name],
            'student' => $student === null ? null : ['public_id' => $student->studentPublicId, 'display_name' => $name],
            'status' => $plan->status,
            'published_at' => $plan->published_at,
        ];
    }

    /**
     * Persona y ficha no dependen de la fecha: vale cualquiera.
     *
     * @param  list<AdaptationPlan>  $plans
     * @return array{0: array<int, EnrollmentDayEntry>, 1: array<int, mixed>} por id de matrícula y nombres por id de persona
     */
    private function students(array $plans): array
    {
        $enrollments = $plans === [] ? [] : $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (AdaptationPlan $p): int => (int) $p->enrollment_id, $plans))));
        $publicIds = array_values(array_map(static fn ($e): string => $e->publicId, $enrollments));
        $students = [];

        foreach ($publicIds === [] ? [] : $this->roster->dayEntriesByPublicIds($publicIds, CarbonImmutable::today()) as $entry) {
            $students[$entry->enrollmentId] = $entry;
        }

        return [$students, $this->people->refsByIds(array_values(array_map(static fn (EnrollmentDayEntry $s): int => $s->studentPersonId, $students)))];
    }
}
