<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-38` (issue #897): una etapa con períodos de evaluación vivos no se borra. Cuenta los del
 * centro entero y no bloquea filas (`RN-CURSO-32`).
 */
final class EvaluationPeriodStructureDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::EducationLevel;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = EvaluationPeriod::query()->where('education_level_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('evaluation_periods', $count) : null;
    }
}
