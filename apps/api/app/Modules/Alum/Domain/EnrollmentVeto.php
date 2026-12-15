<?php

namespace App\Modules\Alum\Domain;

use App\Modules\Curso\Domain\ModuleScopedContribution;

/**
 * REQ-ALUM/funcional.md §7.2, REQ-ACAD/asistencia.md §8.2.1 (1.13-a1, `REQ-ACAD-003`): veto de una operación sobre una
 * matrícula, con la forma de `RN-CURSO-30` y de `StructureDeletionVeto`. Lo registra el módulo dueño de los datos
 * (asistencia, calificaciones, informes) y `alum` lo ejecuta solo si ese módulo está contratado (`RN-CURSO-60`, vía
 * `moduleCode()`). Se ejecuta dentro de la transacción de la operación: **debe ser acotado** y **no puede bloquear
 * filas de otros módulos**.
 */
interface EnrollmentVeto extends ModuleScopedContribution
{
    /** Código de módulo del descriptor (`ADR-045`) del módulo dueño. */
    public function moduleCode(): string;

    /** Caso que veta. */
    public function appliesTo(): EnrollmentVetoCase;

    /** @return EnrollmentVetoFailure|null `null` si la operación no está vetada */
    public function check(EnrollmentVetoContext $context): ?EnrollmentVetoFailure;
}
