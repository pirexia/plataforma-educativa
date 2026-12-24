<?php

namespace App\Modules\Calif\Infrastructure;

use App\Models\User;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\CompetencyResult;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-CALIF/permisos.md §3.1 (1.16-a, `RN-CALIF-35`, `ADR-044 §3.4`): `grupo` sobre `evaluacion`, `calificacion` y
 * `boletin` (`1.17-a`), una instancia por recurso (el registro es por par). Evaluaciones de grupo de los grupos de `groupIdsFor`; las calificaciones
 * heredan el alcance de su evaluación de grupo, igual que emisiones y boletines; los elementos ponderados también, y sus notas, el de su elemento (1.16-b).
 *
 * Falla en cerrado: modelo inesperado o usuario sin asignación ⇒ ninguna fila. No consulta los modelos (`AR-10`): delega
 * en `CalifScopeService`, de forma perezosa (`CA-PERM-030`).
 */
final class CalifGrupoScopeResolver implements ScopeResolver
{
    /** @param  'evaluacion'|'calificacion'|'boletin'|'evaluacion_competencias'  $resourceName */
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
        $expected = match ($this->resourceName) {
            'evaluacion' => [GroupEvaluation::class],
            'calificacion' => [Grade::class, GradingComponent::class, ComponentGrade::class],
            'boletin' => [ReportCard::class, ReportCardRun::class],
            'evaluacion_competencias' => [CompetencyResult::class],
        };

        if (! in_array($model::class, $expected, true)) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(CalifScopeService::class);
        $groupIds = $service->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        if ($model instanceof GroupEvaluation) {
            return $query->whereIn($model->qualifyColumn('group_id'), $groupIds);
        }

        $inGroups = fn (Builder $q) => $q->whereIn($q->getModel()->qualifyColumn('group_evaluation_id'), $service->evaluationIdsInGroups($groupIds));

        // La nota de elemento hereda el alcance de su elemento.
        return $model instanceof ComponentGrade ? $query->whereHas('component', $inGroups) : $query->where($inGroups);
    }
}
