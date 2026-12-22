<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodVeto;
use App\Modules\Acad\Domain\AcademicPeriodVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Acad\Domain\VetoOperation;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-14`, `CA-CALIF-004`: un período lectivo referenciado por un período de evaluación vivo
 * no se borra ni cambia de tipo. El cambio de fechas se admite. Cuenta acotada, sin bloquear filas.
 */
final class EvaluationPeriodAcademicPeriodVeto implements AcademicPeriodVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function check(AcademicPeriodVetoContext $context): ?VetoFailure
    {
        if ($context->operation !== VetoOperation::Deletion && ! $context->typeChanged) {
            return null;
        }

        $count = EvaluationPeriod::query()->where('academic_period_id', $context->periodId)->count();

        return $count > 0 ? new VetoFailure('evaluation_periods', $count) : null;
    }
}
