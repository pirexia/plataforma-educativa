<?php

namespace App\Modules\Alum\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-ALUM/funcional.md §7.2, REQ-ACAD/asistencia.md §8.2 (1.13-a1, `REQ-ACAD-003`, `RN-ACAD-167`): lista de un grupo en una
 * fecha. Sin efectos, solo del centro actual (INV-001), una consulta por llamada. Falla en cerrado: módulo `alum` no
 * contratado o grupo desconocido ⇒ lista vacía.
 */
interface EnrollmentRoster
{
    /**
     * Matrículas `activa` y vivas del grupo con `enrolled_on` no posterior a `$date` (fecha civil del centro), por id de
     * matrícula. El orden por nombre lo pone quien consume (`RN-ACAD-167`).
     *
     * @return list<RosterEntry>
     */
    public function activeEnrollmentsOfGroup(int $groupId, CarbonImmutable $date): array;
}
