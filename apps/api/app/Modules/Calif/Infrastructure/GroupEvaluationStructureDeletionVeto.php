<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\GroupEvaluation;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-29`, `CA-CALIF-020`: un grupo con evaluaciones de grupo vivas no se borra. Cuenta las
 * del centro entero, sin ámbito de actor y sin bloquear filas (`RN-CURSO-32`).
 */
final class GroupEvaluationStructureDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::Group;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = GroupEvaluation::query()->where('group_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('group_evaluations', $count) : null;
    }
}
