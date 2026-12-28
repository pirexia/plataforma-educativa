<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Inf\Domain\Models\AdaptationPlan;

/**
 * REQ-INF/funcional.md §13.5.2 punto 9 (1.18-d, `CA-INF-134`): una matrícula con plan **vivo** no se anula
 * (`409 alum.conflict.has_dependents`, dependiente `infant_adaptation_plans`). Sin ámbito de actor y sin bloquear filas.
 */
final class InfantAdaptationEnrollmentVeto implements EnrollmentVeto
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

        $count = AdaptationPlan::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();

        return $count === 0 ? null : new EnrollmentVetoFailure('infant_adaptation_plans', $count);
    }
}
