<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Inf\Domain\Models\InfantRatioException;

/**
 * REQ-INF/funcional.md §13.2.2 punto 4, api.md §1.8 (1.18-a2, `CA-INF-101`): una matrícula que consumió una excepción de
 * ratio no se anula (`409 alum.conflict.has_dependents`, dependiente `infant_ratio_exception`), aunque después cambiara de
 * grupo. Se cierra con la baja.
 */
final class InfantRatioExceptionEnrollmentVeto implements EnrollmentVeto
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

        $count = InfantRatioException::query()
            ->where('enrollment_id', $context->enrollmentId)
            ->where('kind', InfantRatioException::KIND_CONSUMPTION)
            ->count();

        return $count === 0 ? null : new EnrollmentVetoFailure('infant_ratio_exception', $count);
    }
}
