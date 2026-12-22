<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\SubjectStructureDeletionVeto;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-38` (issue #897): no se borra una etapa ni una asignatura con asignaciones de escala
 * vivas. Dos instancias (una por entidad). Retirar la asignatura de un grupo no se veta: la asignación es de la etapa, no
 * del grupo (por eso implementa `SubjectStructureDeletionVeto`).
 */
final class ScaleAssignmentStructureDeletionVeto implements SubjectStructureDeletionVeto
{
    public function __construct(private readonly StructureEntity $entity) {}

    public function moduleCode(): string
    {
        return 'calif';
    }

    public function appliesTo(): StructureEntity
    {
        return $this->entity;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $column = $this->entity === StructureEntity::Subject ? 'subject_id' : 'education_level_id';
        $count = GradingScaleAssignment::query()->where($column, $internalId)->count();

        return $count > 0 ? new VetoFailure('grading_scale_assignments', $count) : null;
    }

    public function checkGroupRemoval(int $subjectId, int $groupId): ?VetoFailure
    {
        return null;
    }
}
