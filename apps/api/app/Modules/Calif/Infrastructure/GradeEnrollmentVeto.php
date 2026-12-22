<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-29`, `CA-CALIF-020`: una matrícula con calificaciones vivas no se anula. Solo el caso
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

        // T2: la tabla `grades` y su modelo llegan con las migraciones; entonces pasa a consultarse por `Grade`.
        $count = DB::table('grades')
            ->where('tenant_id', app(TenantContext::class)->tenantId())
            ->where('academic_year_id', $context->academicYearId)
            ->where('enrollment_id', $context->enrollmentId)
            ->whereNull('deleted_at')
            ->count();

        return $count > 0 ? new EnrollmentVetoFailure('grades', $count) : null;
    }
}
