<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Calif\Domain\Models\CompetencyResult;

/**
 * REQ-CALIF/competencias-1.16-c.md `RN-CALIF-75`: una matrícula con valoraciones de competencias vivas no se anula.
 * Recuento del centro entero, sin ámbito de actor y sin bloquear filas (como `GradeEnrollmentVeto`).
 */
final class CompetencyResultEnrollmentVeto implements EnrollmentVeto
{
    public function moduleCode(): string
    {
        return 'calif';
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

        $count = CompetencyResult::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();

        return $count > 0 ? new EnrollmentVetoFailure('competency_results', $count) : null;
    }
}
