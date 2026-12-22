<?php

namespace App\Modules\Calif\Infrastructure;

use App\Models\User;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-CALIF/permisos.md §3.1 (1.16-a, `RN-CALIF-35`, `ADR-044 §3.4`): `grupo` sobre `evaluacion` y sobre `calificacion`
 * (dos instancias, el registro es por par). Evaluaciones de grupo de los grupos de `groupIdsFor`; las calificaciones
 * heredan el alcance de su evaluación de grupo.
 *
 * Falla en cerrado: modelo inesperado o usuario sin asignación ⇒ ninguna fila. No consulta los modelos (`AR-10`): delega
 * en `CalifScopeService`, de forma perezosa (`CA-PERM-030`).
 */
final class CalifGrupoScopeResolver implements ScopeResolver
{
    /** @param  'evaluacion'|'calificacion'  $resourceName */
    public function __construct(private readonly string $resourceName) {}

    public function scope(): Scope
    {
        return Scope::Grupo;
    }

    public function resource(): string
    {
        return $this->resourceName;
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
        $expected = $this->resourceName === 'evaluacion' ? GroupEvaluation::class : Grade::class;

        if (! $model instanceof $expected) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(CalifScopeService::class);
        $groupIds = $service->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof Grade
            ? $query->whereIn($model->qualifyColumn('group_evaluation_id'), $service->evaluationIdsInGroups($groupIds))
            : $query->whereIn($model->qualifyColumn('group_id'), $groupIds);
    }
}
