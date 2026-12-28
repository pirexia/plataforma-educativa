<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Inf\Application\DevelopmentReportReader;

/**
 * REQ-INF/funcional.md §13.4.2 punto 10 (1.18-c, `CA-INF-122`): una matrícula con informes vivos no se anula. Sin ámbito de
 * actor y sin bloquear filas.
 */
final class InfantReportEnrollmentVeto implements EnrollmentVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function appliesTo(): EnrollmentVetoCase
    {
        return EnrollmentVetoCase::Annulment;
    }

    public function check(EnrollmentVetoContext $context): ?EnrollmentVetoFailure
    {
        if ($context->enrollmentId === null) {
            return null;
        }

        $count = app(DevelopmentReportReader::class)->liveCountOfEnrollment($context->academicYearId, $context->enrollmentId);

        return $count === 0 ? null : new EnrollmentVetoFailure('infant_development_reports', $count);
    }
}
