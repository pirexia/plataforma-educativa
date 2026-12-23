<?php

namespace App\Modules\Alum\Domain;

/**
 * §7.2 (1.13-a1): un veto de matrícula que se cumple. `dependent` es la clave técnica del dependiente (p. ej.
 * `attendance_marks`), con nombre visible en `alum.dependents.{dependent}`; `count` el recuento de filas vivas.
 *
 * `errorCode` y `errorParams` (1.18-a1, `OPEN-INF-27` A; ampliación aditiva): error propio del veto. Con `errorCode`, `alum`
 * responde `409` con ese código (que es también la clave de su mensaje, en las traducciones del módulo dueño) y esos
 * parámetros, en vez de `alum.conflict.has_dependents`. Los parámetros no llevan datos personales.
 */
final readonly class EnrollmentVetoFailure
{
    /**
     * @param  array<string, string|int|float>  $errorParams
     */
    public function __construct(
        public string $dependent,
        public int $count,
        public ?string $errorCode = null,
        public array $errorParams = [],
    ) {}
}
