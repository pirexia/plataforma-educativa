<?php

namespace App\Modules\Asistencia\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;

/**
 * REQ-ACAD/asistencia.md §3.2, §8.2.1 (1.13-a2, `RN-ACAD-175`, `CA-ACAD-176`): veto de **anulación** de matrícula. Una
 * matrícula con marcas vivas no se anula (`DELETE`); la **baja** (`status = 'baja'`) no se veta: es el caso normal de un
 * alumno que se va y sus marcas se conservan. Solo registra el caso `Annulment` en el registro único de `alum`; el alta y
 * el cambio de grupo no son de asistencia.
 *
 * Se ejecuta dentro de la transacción de la operación (acotado, sin bloquear filas de `asistencia`): una cuenta por el
 * índice `(tenant_id, academic_year_id, enrollment_id)` de marcas vivas. No es una lectura con ámbito del actor: cuenta las
 * marcas del centro entero. Lo registra `AsistenciaServiceProvider::boot()`; `alum` lo ejecuta solo si `asistencia` está
 * contratado (`RN-CURSO-60`, vía `moduleCode()`).
 */
final class AttendanceMarkEnrollmentVeto implements EnrollmentVeto
{
    public function moduleCode(): string
    {
        return 'asistencia';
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

        $count = AttendanceMark::query()
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->count();

        return $count > 0 ? new EnrollmentVetoFailure('attendance_marks', $count) : null;
    }
}
