<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;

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
        // También elementos y sus notas (`funcional.md §14.2` P3).
        $count = Grade::query()->where('grading_scale_id', $context->scaleId)->count()
            + GradingComponent::query()->where('grading_scale_id', $context->scaleId)->count()
            + ComponentGrade::query()->whereHas('component', fn ($component) => $component->where('grading_scale_id', $context->scaleId))->count();

        return $count > 0 ? new VetoFailure('grades', $count) : null;
    }
}
