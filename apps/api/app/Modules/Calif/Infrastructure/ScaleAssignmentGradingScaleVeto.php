<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-17`, `CA-CALIF-006`: una escala **asignada** está en uso. `acad` solo consulta en el
 * borrado y en los cambios que afectan a calificar o a «aprobado» (`RN-ACAD-77`), así que se veta todo lo consultado.
 */
final class ScaleAssignmentGradingScaleVeto implements GradingScaleVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function check(GradingScaleVetoContext $context): ?VetoFailure
    {
        $count = GradingScaleAssignment::query()->where('grading_scale_id', $context->scaleId)->count();

        return $count > 0 ? new VetoFailure('grading_scale_assignments', $count) : null;
    }
}
