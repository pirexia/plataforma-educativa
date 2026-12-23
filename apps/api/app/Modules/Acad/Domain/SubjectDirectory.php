<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/asistencia.md §8.2 (1.13-a2, ampliación aprobada el 2026-12-15) y `funcional.md §18.7`: resuelve asignaturas a su
 * resumen. Solo lectura, solo filas vivas del centro actual (INV-001): un id inexistente, borrado o de otro centro no
 * aparece. Dos consultas por lote (asignaturas y sus cursos de etapa), memoizadas
 * por petición.
 */
interface SubjectDirectory
{
    /**
     * @param  list<int>  $ids
     * @return array<int, SubjectSummary> por id interno
     */
    public function findManyById(array $ids): array;

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a): las asignaturas que cursa un grupo (`group_subjects` vivas del centro), por
     * `position`, `code` e id. Un grupo inexistente, borrado o de otro centro no cursa ninguna.
     *
     * @return list<SubjectSummary>
     */
    public function subjectsOfGroup(int $groupId): array;

    /** REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): la asignatura viva de ese `public_id`, o `null`. */
    public function findByPublicId(string $publicId): ?SubjectSummary;

    /**
     * Issue #977: la asignatura viva, bloqueada `FOR SHARE` hasta el final de la transacción (su borrado la toma
     * `FOR UPDATE`); `null` si ya no existe. Exige transacción abierta.
     */
    public function lockAliveForShare(int $id): ?SubjectSummary;
}
