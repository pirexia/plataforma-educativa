<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\SubjectStructureDeletionVeto;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-29`, `CA-CALIF-020`: una asignatura con calificaciones vivas no se borra ni se quita
 * del grupo en cuya evaluación están. Cuenta las del centro entero, sin ámbito de actor y sin bloquear filas.
 */
final class GradeSubjectStructureDeletionVeto implements SubjectStructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::Subject;
    }

    public function check(int $internalId): ?VetoFailure
    {
        // También elementos y sus notas (`funcional.md §14.2` P3).
        $count = Grade::query()->where('subject_id', $internalId)->count()
            + GradingComponent::query()->where('subject_id', $internalId)->count()
            + ComponentGrade::query()->whereHas('component', fn ($component) => $component->where('subject_id', $internalId))->count();

        return $count > 0 ? new VetoFailure('grades', $count) : null;
    }

    public function checkGroupRemoval(int $subjectId, int $groupId): ?VetoFailure
    {
        $inGroup = fn ($evaluation) => $evaluation->where('group_id', $groupId);
        $count = Grade::query()->where('subject_id', $subjectId)->whereHas('groupEvaluation', $inGroup)->count()
            + GradingComponent::query()->where('subject_id', $subjectId)->whereHas('groupEvaluation', $inGroup)->count()
            + ComponentGrade::query()->whereHas('component', fn ($component) => $component
                ->where('subject_id', $subjectId)->whereHas('groupEvaluation', $inGroup))->count();

        return $count > 0 ? new VetoFailure('grades', $count) : null;
    }
}
