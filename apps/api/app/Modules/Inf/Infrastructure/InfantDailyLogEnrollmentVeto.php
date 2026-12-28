<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Inf\Domain\Models\DailyLog;

/**
 * REQ-INF/funcional.md §13.3.2 punto 10 (1.18-b, `CA-INF-032`): una matrícula con partes **vivos** no se anula
 * (`409 alum.conflict.has_dependents`, dependiente `infant_daily_logs`). Sin ámbito de actor y sin bloquear filas.
 */
final class InfantDailyLogEnrollmentVeto implements EnrollmentVeto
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

        $count = DailyLog::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();

        return $count === 0 ? null : new EnrollmentVetoFailure('infant_daily_logs', $count);
    }
}
