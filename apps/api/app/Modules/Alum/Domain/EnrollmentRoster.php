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
     * REQ-INF (1.18-a1, `RN-INF-06`; decisión del 2026-12-22): alumnos que **ocupan plaza** en el grupo. Cuentan las
     * matrículas `activa`, sea cual sea su `enrolled_on`, y las `baja` cuya `withdrawn_on` es posterior a `$today` (fecha
     * civil del centro): ese alumno sigue asistiendo hasta entonces. Cada alumno cuenta una vez. Falla en cerrado como el resto.
     */
    public function occupancyOfGroup(int $groupId, CarbonImmutable $today): int;

    /**
     * REQ-INF/funcional.md §13.2.2 punto 3 (1.18-a2, `OPEN-INF-32`): las matrículas que **ocupan plaza** en el grupo en
     * `$date`, con la misma vara que `occupancyOfGroup()` (`activa`, o `baja` con `withdrawn_on` posterior), por id. Con
     * `$startedOnly`, solo las ya iniciadas (`enrolled_on` no posterior a `$date`). Una entrada por matrícula (quien cuente
     * alumnos agrupa por `studentPersonId`). Falla en cerrado como el resto.
     *
     * @return list<RosterEntry>
     */
    public function occupyingEnrollmentsOfGroup(int $groupId, CarbonImmutable $date, bool $startedOnly = false): array;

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

    /**
     * REQ-INF/funcional.md §13.3.2 punto 1 (1.18-b, `ADR-048`, método aditivo): de las matrículas **vivas** de esos `public_id`,
     * curso académico, grupo actual, si ocupan plaza en `$date` (misma vara que `occupyingEnrollmentsOfGroup()` con
     * `$startedOnly`: ya iniciada y `activa`, o `baja` con `withdrawn_on` posterior), persona y `public_id` de la ficha. Sin
     * nombres. Los inexistentes, de otro centro o de alumnos borrados no aparecen. Una consulta por lote. Falla en cerrado.
     *
     * @param  list<string>  $publicIds
     * @return array<string, EnrollmentDayEntry> por `public_id` de matrícula
     */
    public function dayEntriesByPublicIds(array $publicIds, CarbonImmutable $date): array;

    /**
     * REQ-CALIF (issue #975): bloquea `FOR SHARE` las matrículas vivas de esos `public_id` hasta el final de la transacción en
     * curso, para que no se anulen mientras el consumidor escribe sobre ellas. Se llama **antes** de leer la lista, que así
     * refleja lo ya confirmado. Los inexistentes o anulados no se bloquean.
     *
     * @param  list<string>  $publicIds
     *
     * @throws \LogicException si no hay una transacción abierta
     */
    public function lockForShare(array $publicIds): void;
}
