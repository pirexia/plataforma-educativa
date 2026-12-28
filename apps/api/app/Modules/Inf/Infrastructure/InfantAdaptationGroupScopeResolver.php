<?php

namespace App\Modules\Inf\Infrastructure;

use App\Models\User;
use App\Modules\Inf\Application\AdaptationPlanReader;
use App\Modules\Inf\Application\AdaptationScopeService;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\AdaptationPlanDay;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-d, `ADR-044 §3.4`, `ADR-063 §5.2`): `grupo` sobre `adaptacion_infantil`: planes cuyo grupo (el de su creación, §13.5.2 punto 4) está en `TeachingMembership::groupIdsFor`; los días, por su plan. Falla en cerrado y resuelve sus servicios de
 * forma perezosa (`CA-PERM-030`).
 */
final class InfantAdaptationGroupScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::Grupo;
    }

    public function resource(): string
    {
        return 'adaptacion_infantil';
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

        if (! $model instanceof AdaptationPlan && ! $model instanceof AdaptationPlanDay) {
            return $query->whereRaw('1 = 0');
        }

        $groupIds = app(AdaptationScopeService::class)->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof AdaptationPlanDay
            ? $query->whereIn($model->qualifyColumn('plan_id'), app(AdaptationPlanReader::class)->idsInGroups($groupIds))
            : $query->whereIn($model->qualifyColumn('group_id'), $groupIds);
    }
}
