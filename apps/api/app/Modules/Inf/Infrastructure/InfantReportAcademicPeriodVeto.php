<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodVeto;
use App\Modules\Acad\Domain\AcademicPeriodVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Acad\Domain\VetoOperation;
use App\Modules\Inf\Application\DevelopmentReportReader;

/**
 * REQ-INF/funcional.md §13.4.2 punto 10 (1.18-c, `CA-INF-054`): un período con informes vivos no se borra ni cambia de tipo;
 * las fechas sí se admiten.
 */
final class InfantReportAcademicPeriodVeto implements AcademicPeriodVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function check(AcademicPeriodVetoContext $context): ?VetoFailure
    {
        if ($context->operation !== VetoOperation::Deletion && ! $context->typeChanged) {
            return null;
        }

        $count = app(DevelopmentReportReader::class)->liveCountOfPeriod($context->periodId);

        return $count > 0 ? new VetoFailure('infant_development_reports', $count) : null;
    }
}
