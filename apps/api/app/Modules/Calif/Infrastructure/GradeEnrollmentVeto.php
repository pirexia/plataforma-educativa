<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-29`, `CA-CALIF-020`: una matrícula con calificaciones o notas de elemento vivas no se anula. Solo el caso
 * `Annulment` del registro único de `alum`, que lo ejecuta si `calif` está contratado (`RN-CURSO-60`).
 *
 * Se ejecuta dentro de la transacción de la anulación: una sola cuenta acotada a la matrícula, sin bloquear filas. No es
 * una lectura con ámbito del actor: cuenta las calificaciones del centro entero.
 */
final class GradeEnrollmentVeto implements EnrollmentVeto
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

        $count = Grade::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();
        // Puede haber nota de elemento sin calificación (`funcional.md §14.2` P3).
        $count += ComponentGrade::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();

        return $count > 0 ? new EnrollmentVetoFailure('grades', $count) : null;
    }
}
