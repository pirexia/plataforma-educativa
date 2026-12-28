<?php

namespace App\Modules\Inf\Application;

use App\Modules\Inf\Domain\Models\DailyLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * REQ-INF/permisos.md §3.1 (1.18-b, `REQ-INF-003`): fichero sancionado de `AR-10` para `agenda_infantil`. Vetos,
 * resolutores y lista del día: **sin ámbito de actor** (cuentan el centro entero o un grupo ya autorizado por quien llama) y
 * solo partes vivos. Las consultas acotadas por ámbito (`ScopedQuery`) están en `DailyLogService`.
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

    /**
     * Parte vivo de una matrícula en una fecha (`RN-INF-20`), sin ámbito de actor: el llamador comprueba el alcance. Con
     * `$lock` (#1124), `FOR SHARE`: quien va a anotar espera a un borrado en curso (`FOR UPDATE`) y ya no ve el parte borrado.
     */
    public function ofEnrollmentOn(int $enrollmentId, string $date, bool $lock = false): ?DailyLog
    {
        return DailyLog::query()->where('enrollment_id', $enrollmentId)->whereDate('log_date', $date)
            ->when($lock, static fn (Builder $q) => $q->sharedLock())->first();
    }

    /** @return Collection<int, DailyLog> partes vivos de un grupo en una fecha, con sus anotaciones; `$lock` como arriba */
    public function ofGroupOn(int $groupId, string $date, bool $lock = false): Collection
    {
        return DailyLog::query()->with('entries')->where('group_id', $groupId)->whereDate('log_date', $date)->orderBy('id')
            ->when($lock, static fn (Builder $q) => $q->sharedLock())->get();
    }

    /**
     * De esas matrículas, las que tienen parte vivo esa fecha **en otro grupo** (§13.3.2 punto 2).
     *
     * @param  list<int>  $enrollmentIds
     * @return list<int>
     */
    public function enrollmentIdsWithLogInOtherGroup(array $enrollmentIds, int $groupId, string $date): array
    {
        return array_values(array_map('intval', DailyLog::query()->whereIn('enrollment_id', $enrollmentIds)->whereDate('log_date', $date)
            ->where('group_id', '!=', $groupId)->pluck('enrollment_id')->all()));
    }
}
