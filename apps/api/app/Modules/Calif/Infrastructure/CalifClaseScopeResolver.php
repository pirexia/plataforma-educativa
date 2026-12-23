<?php

namespace App\Modules\Calif\Infrastructure;

use App\Models\User;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-CALIF/permisos.md §3.1 (1.16-a, `RN-CALIF-34`, `-35`): `clase` sobre `calificacion` y sobre `evaluacion` (dos
 * instancias, el registro es por par). Calificaciones cuyo par (grupo de la evaluación de grupo, asignatura) está en
 * `TeachingMembership::classPairsFor` (también elementos ponderados y sus notas, 1.16-b); evaluaciones de grupo de los grupos de esos pares (decisión del usuario,
 * 2026-12-22: el docente ve las de sus clases). Las tutorías no cuentan.
 *
 * Falla en cerrado: modelo inesperado o usuario sin asignación ⇒ ninguna fila. No consulta los modelos (`AR-10`).
 */
final class CalifClaseScopeResolver implements ScopeResolver
{
    /** @param  'evaluacion'|'calificacion'  $resourceName */
    public function __construct(private readonly string $resourceName) {}

    public function scope(): Scope
    {
        return Scope::Clase;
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

        $expected = $this->resourceName === 'evaluacion'
            ? [GroupEvaluation::class]
            : [Grade::class, GradingComponent::class, ComponentGrade::class];

        if (! in_array($model::class, $expected, true)) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(CalifScopeService::class);
        $subjectsByGroup = [];

        foreach ($service->classPairsOf($subject) as $pair) {
            $subjectsByGroup[$pair['group_id']][] = $pair['subject_id'];
        }

        if ($subjectsByGroup === []) {
            return $query->whereRaw('1 = 0');
        }

        if ($model instanceof GroupEvaluation) {
            return $query->whereIn($model->qualifyColumn('group_id'), array_keys($subjectsByGroup));
        }

        $inClasses = fn (Builder $q) => $q->where(function (Builder $outer) use ($service, $subjectsByGroup): void {
            foreach ($subjectsByGroup as $groupId => $subjectIds) {
                $outer->orWhere(fn (Builder $inner) => $inner
                    ->whereIn($inner->getModel()->qualifyColumn('group_evaluation_id'), $service->evaluationIdsInGroups([$groupId]))
                    ->whereIn($inner->getModel()->qualifyColumn('subject_id'), $subjectIds));
            }
        });

        // La nota de elemento hereda el alcance de su elemento.
        return $model instanceof ComponentGrade ? $query->whereHas('component', $inClasses) : $query->where($inClasses);
    }
}
