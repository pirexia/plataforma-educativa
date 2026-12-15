<?php

namespace App\Modules\Acad\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-ACAD/asistencia.md §8.2 (1.13-a1, `REQ-ACAD-003`, `RN-ACAD-165`, `RN-ACAD-177`) y `funcional.md §18.7`: lectura del
 * horario para otros módulos (la asistencia primero; portales y PDF después). Ids internos, solo filas vivas del centro
 * actual (INV-001), sin efectos ni bloqueos y memoizada por petición. `$date` es la fecha civil del centro.
 */
interface TimetableSessionDirectory
{
    /**
     * Sesiones del usuario (por sus asignaciones docentes vivas del curso) que **ocurren** en la fecha: el día de la
     * semana de la franja coincide y su marco es el vigente ese día. Ordenadas por hora de inicio y por id.
     *
     * @return list<TimetableSessionSummary>
     */
    public function sessionsOfUserOn(int $userId, int $academicYearId, CarbonImmutable $date): array;

    /**
     * Una sesión viva por `public_id`, con `occursOnDate` calculado para la fecha; `null` si no existe, está borrada o
     * es de otro centro.
     */
    public function findByPublicIdOn(string $publicId, CarbonImmutable $date): ?TimetableSessionSummary;

    /**
     * REQ-ACAD/asistencia.md §8.2 (1.13-a2, ampliación aprobada el 2026-12-15): sesiones vivas por id interno, de cualquier
     * usuario y fecha, para presentar un pase de lista ya guardado. `occursOnDate` es `false` y no tiene significado aquí.
     * Los ids inexistentes, borrados (o de franja o marco borrados) o de otro centro no aparecen. Una consulta por lote.
     *
     * @param  list<int>  $ids
     * @return array<int, TimetableSessionSummary> por id interno
     */
    public function findManyById(array $ids): array;
}
