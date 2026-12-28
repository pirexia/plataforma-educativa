<?php

namespace App\Modules\Inf\Application;

use App\Modules\Inf\Domain\Models\DailyLog;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-b, `REQ-INF-003`): fichero sancionado de `AR-10` para `agenda_infantil`. En el tramo 1,
 * lo que necesitan los vetos y los resolutores: **sin ámbito de actor** (cuentan el centro entero) y solo partes vivos.
 * Las lecturas con ámbito (`ScopedQuery`) llegan con los *endpoints*.
 */
final class DailyLogReader
{
    /** Partes vivos de un grupo (veto de borrado del grupo y `RN-INF-12`). */
    public function liveCountOfGroup(int $groupId): int
    {
        return DailyLog::query()->where('group_id', $groupId)->count();
    }

    /** @return list<int> cursos académicos con algún parte vivo del centro en curso */
    public function academicYearIds(): array
    {
        return array_values(array_map('intval', DailyLog::query()->distinct()->pluck('academic_year_id')->all()));
    }

    /**
     * Subconsulta (`SELECT id`) de los partes de esos grupos: las anotaciones heredan el alcance de su parte.
     *
     * @param  list<int>  $groupIds
     * @return Builder<DailyLog>
     */
    public function idsInGroups(array $groupIds): Builder
    {
        return DailyLog::query()->whereIn('group_id', $groupIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de los partes **publicados** de esas personas (`RN-INF-24`).
     *
     * @param  list<int>  $personIds
     * @return Builder<DailyLog>
     */
    public function publishedIdsOfStudents(array $personIds): Builder
    {
        return DailyLog::query()->whereIn('student_person_id', $personIds)->where('status', DailyLog::STATUS_PUBLISHED)->select('id');
    }
}
