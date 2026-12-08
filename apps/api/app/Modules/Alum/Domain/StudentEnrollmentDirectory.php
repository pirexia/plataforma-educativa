<?php

namespace App\Modules\Alum\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-ALUM/funcional.md §7.2 (construida en `1.14c` con su primer consumidor, `ADR-048`). Sin efectos, solo del centro actual
 * (INV-001), consultas por lotes (sin N+1). Falla en cerrado: módulo `alum` no contratado o alumno desconocido ⇒ no aparece.
 */
interface StudentEnrollmentDirectory
{
    /**
     * Por alumno, su matrícula `activa` que cubre `$date` (fecha civil del centro): `enrolled_on` no posterior a la fecha y la
     * fecha dentro de las del curso académico. Quien no tiene ninguna no aparece.
     *
     * @param  list<int>  $studentPersonIds
     * @return array<int, CurrentEnrollment> por id de persona del alumno
     */
    public function currentEnrollmentsFor(array $studentPersonIds, CarbonImmutable $date): array;
}
