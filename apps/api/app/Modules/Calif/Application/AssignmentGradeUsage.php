<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-16`, `CA-CALIF-006` (1.16-a): ¿hay calificaciones o elementos ponderados vivos que usan esta asignación? Son
 * las de la escala asignada, en evaluaciones de la etapa, y de su asignatura (la asignación por defecto: de cualquier
 * asignatura sin asignación propia en la etapa). Fichero sancionado de `AR-10`: como los vetos, **cuenta el centro
 * entero**, sin ámbito de actor (una respuesta acotada por ámbito dejaría cambiar una escala en uso), y no devuelve filas.
 *
 * Quien escriba calificaciones (`PUT`) debe bloquear antes la asignación `FOR SHARE`: el cambio y el borrado la bloquean
 * `FOR UPDATE` antes de contar.
 */
final class AssignmentGradeUsage
{
    public function __construct(private readonly CalifScopeService $scope) {}

    public function isUsed(GradingScaleAssignment $assignment): bool
    {
        $periodIds = EvaluationPeriod::query()->where('education_level_id', $assignment->education_level_id)->select('id');

        // Calificaciones y elementos ponderados (`funcional.md §14.2` P3): toda nota de elemento viva cuelga de un elemento
        // vivo, así que contar elementos cubre también sus notas.
        $grades = Grade::query()
            ->where('grading_scale_id', $assignment->grading_scale_id)
            ->whereIn('group_evaluation_id', $this->scope->evaluationIdsOfPeriods($periodIds));
        $components = GradingComponent::query()
            ->where('grading_scale_id', $assignment->grading_scale_id)
            ->whereIn('group_evaluation_id', $this->scope->evaluationIdsOfPeriods($periodIds));

        if ($assignment->subject_id !== null) {
            $grades->where('subject_id', $assignment->subject_id);
            $components->where('subject_id', $assignment->subject_id);
        } else {
            $own = GradingScaleAssignment::query()
                ->where('education_level_id', $assignment->education_level_id)
                ->whereNotNull('subject_id')
                ->select('subject_id');
            $grades->whereNotIn('subject_id', $own);
            $components->whereNotIn('subject_id', $own);
        }

        return $grades->exists() || $components->exists();
    }
}
