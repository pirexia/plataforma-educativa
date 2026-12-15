<?php

namespace App\Modules\Alum\Domain;

/**
 * §7.2 (1.13-a1): un veto de matrícula que se cumple. `dependent` es la clave técnica del dependiente (p. ej.
 * `attendance_marks`), con nombre visible en `alum.dependents.{dependent}`; `count` el recuento de filas vivas.
 */
final readonly class EnrollmentVetoFailure
{
    public function __construct(
        public string $dependent,
        public int $count,
    ) {}
}
