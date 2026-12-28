<?php

namespace App\Modules\Inf\Application;

use App\Modules\Inf\Domain\Models\AdaptationPlan;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-d, `REQ-INF-004`): fichero sancionado de `AR-10` para `adaptacion_infantil`. Vetos,
 * resolutores y unicidad: **sin ámbito de actor** (cuentan el centro entero) y solo planes vivos. Las consultas acotadas por
 * ámbito (`ScopedQuery`) están en `AdaptationPlanService`.
 */
final class AdaptationPlanReader
{
    /** Planes vivos de un grupo (veto de borrado del grupo y `RN-INF-12`). */
    public function liveCountOfGroup(int $groupId): int
    {
        return AdaptationPlan::query()->where('group_id', $groupId)->count();
    }

    /** `RN-INF-60`: ¿tiene ya la matrícula un plan vivo? Sea de quien sea (§13.5.2 punto 4). */
    public function existsForEnrollment(int $enrollmentId): bool
    {
        return AdaptationPlan::query()->where('enrollment_id', $enrollmentId)->exists();
    }

    /** @return list<int> cursos académicos con algún plan vivo del centro en curso */
    public function academicYearIds(): array
    {
        return array_values(array_map('intval', AdaptationPlan::query()->distinct()->pluck('academic_year_id')->all()));
    }

    /**
     * Subconsulta (`SELECT id`) de los planes de esos grupos: los días heredan el alcance de su plan.
     *
     * @param  list<int>  $groupIds
     * @return Builder<AdaptationPlan>
     */
    public function idsInGroups(array $groupIds): Builder
    {
        return AdaptationPlan::query()->whereIn('group_id', $groupIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de los planes **publicados** de esas personas (`RN-INF-61`).
     *
     * @param  list<int>  $personIds
     * @return Builder<AdaptationPlan>
     */
    public function publishedIdsOfStudents(array $personIds): Builder
    {
        return AdaptationPlan::query()->whereIn('student_person_id', $personIds)->where('status', AdaptationPlan::STATUS_PUBLISHED)->select('id');
    }
}
