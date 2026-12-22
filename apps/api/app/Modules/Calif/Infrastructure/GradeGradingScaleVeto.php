<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\Grade;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-17`, `CA-CALIF-006`: una escala **con calificaciones vivas** está en uso, aunque ya no
 * esté asignada. Cuenta las del centro entero, sin ámbito de actor y sin bloquear filas.
 */
final class GradeGradingScaleVeto implements GradingScaleVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function check(GradingScaleVetoContext $context): ?VetoFailure
    {
        $count = Grade::query()->where('grading_scale_id', $context->scaleId)->count();

        return $count > 0 ? new VetoFailure('grades', $count) : null;
    }
}
