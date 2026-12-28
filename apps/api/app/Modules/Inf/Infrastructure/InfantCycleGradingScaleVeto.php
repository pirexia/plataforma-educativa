<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Acad\Domain\VetoOperation;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;

/**
 * REQ-INF/funcional.md §13.4.2 punto 10 (1.18-c, `CA-INF-057`): la escala elegida para un ciclo no se borra.
 */
final class InfantCycleGradingScaleVeto implements GradingScaleVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function check(GradingScaleVetoContext $context): ?VetoFailure
    {
        if ($context->operation !== VetoOperation::Deletion) {
            return null;
        }

        $count = InfantCycleLevel::query()->where('development_scale_id', $context->scaleId)->count();

        return $count > 0 ? new VetoFailure('infant_cycle_levels', $count) : null;
    }
}
