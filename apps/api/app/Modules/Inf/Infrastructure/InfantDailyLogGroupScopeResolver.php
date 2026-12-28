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
 * REQ-INF/permisos.md §3.1 (1.18-b, `ADR-044 §3.4`, `ADR-063 §5.2`): `grupo` sobre `agenda_infantil`: partes cuyo grupo **del día** (`RN-INF-31`) está en `TeachingMembership::groupIdsFor`; las
 * anotaciones, por su parte. Falla en cerrado y resuelve sus servicios de
 * forma perezosa (`CA-PERM-030`).
 */
final class InfantDailyLogGroupScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::Grupo;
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

        $groupIds = app(DailyLogScopeService::class)->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof DailyLogEntry
            ? $query->whereIn($model->qualifyColumn('daily_log_id'), app(DailyLogReader::class)->idsInGroups($groupIds))
            : $query->whereIn($model->qualifyColumn('group_id'), $groupIds);
    }
}
