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

    /**
     * REQ-ACAD/asistencia.md §8.2 (1.13-a2, ampliación aprobada el 2026-12-15): las matrículas **vivas** del centro de esos ids
     * internos, de **cualquier estado** (una dada de baja o de otro grupo se resuelve igual: su marca vive en un pase
     * antiguo). Un alumno borrado lógicamente no aparece. Una consulta por lote. Falla en cerrado: módulo `alum` no
     * contratado, ids inexistentes o de otro centro ⇒ no aparecen.
     *
     * @param  list<int>  $ids
     * @return array<int, RosterEntry> por id de matrícula
     */
    public function entriesByIds(array $ids): array;

    /**
     * Igual que `entriesByIds()` por `public_id` de matrícula.
     *
     * @param  list<string>  $publicIds
     * @return array<string, RosterEntry> por `public_id` de matrícula
     */
    public function entriesByPublicIds(array $publicIds): array;
}
