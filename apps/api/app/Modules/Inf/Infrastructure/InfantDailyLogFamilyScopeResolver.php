<?php

namespace App\Modules\Inf\Infrastructure;

use App\Models\User;
use App\Modules\Inf\Application\DailyLogReader;
use App\Modules\Inf\Application\DailyLogScopeService;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-b, `ADR-044 §3.4`, `ADR-063 §5.2`): `unidad_familiar` sobre `agenda_infantil`: partes **publicados** de los alumnos con vínculo activo que no restringe `salud`
 * (`RN-INF-24`, `RN-INF-71`); las anotaciones, por su parte. Falla en cerrado y resuelve sus servicios de
 * forma perezosa (`CA-PERM-030`).
 */
final class InfantDailyLogFamilyScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::UnidadFamiliar;
    }

    public function resource(): string
    {
        return 'agenda_infantil';
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $subject): Builder
    {
        $model = $query->getModel();

        if (! $model instanceof DailyLog && ! $model instanceof DailyLogEntry) {
            return $query->whereRaw('1 = 0');
        }

        $personIds = app(DailyLogScopeService::class)->familyStudentPersonIdsOf($subject);

        if ($personIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof DailyLogEntry
            ? $query->whereIn($model->qualifyColumn('daily_log_id'), app(DailyLogReader::class)->publishedIdsOfStudents($personIds))
            : $query->whereIn($model->qualifyColumn('student_person_id'), $personIds)
                ->where($model->qualifyColumn('status'), DailyLog::STATUS_PUBLISHED);
    }
}
