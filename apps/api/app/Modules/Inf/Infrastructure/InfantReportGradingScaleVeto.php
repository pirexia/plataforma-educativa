<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Acad\Domain\VetoOperation;
use App\Modules\Inf\Application\DevelopmentReportReader;

/**
 * REQ-INF/funcional.md §13.4.2 punto 10 (1.18-c): una escala usada por informes vivos no se borra ni se alteran sus valores.
 * Añadir valores o cambiar etiquetas no consulta (límite conocido, punto 6).
 */
final class InfantReportGradingScaleVeto implements GradingScaleVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function check(GradingScaleVetoContext $context): ?VetoFailure
    {
        if ($context->operation !== VetoOperation::Deletion && $context->changedFields === [] && $context->removedValueIds === [] && $context->changedValueIds === []) {
            return null;
        }

        $count = app(DevelopmentReportReader::class)->liveCountOfScale($context->scaleId);

        return $count > 0 ? new VetoFailure('infant_development_reports', $count) : null;
    }
}
