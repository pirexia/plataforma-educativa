<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/funcional.md §18.7, `RN-ACAD-98` (`ADR-063 §5.3`): pertenencia
 * docente de un usuario. Solo filas vivas del centro actual; memoizada por
 * petición; sin bloqueos. `classPairsFor` se construye en `1.13-a1` (REQ-ACAD-003, RN-ACAD-180).
 */
interface TeachingMembership
{
    /**
     * `grupo(u, curso)`: ids internos de los grupos de sus tutorías vivas ∪ los
     * de sus asignaciones vivas (una asignación a un subgrupo se proyecta sobre
     * su grupo), listos para un `whereIn`.
     *
     * @return list<int>
     */
    public function groupIdsFor(int $userId, int $academicYearId): array;

    /**
     * REQ-CALIF/funcional.md §7.3 (`RN-CALIF-09`, 1.16-b): ids internos de los grupos de las **tutorías vivas** del
     * usuario en el curso, **sin** las asignaciones. Misma forma que `groupIdsFor`, con su propia memoria.
     *
     * @return list<int>
     */
    public function tutoredGroupIdsFor(int $userId, int $academicYearId): array;

    /**
     * `clase(u, curso)` (`RN-ACAD-98`): pares (grupo, asignatura) de sus asignaciones vivas del curso; una asignación a
     * un subgrupo se proyecta sobre su grupo. Sin duplicados, ordenados por grupo y asignatura. Las tutorías no cuentan.
     *
     * @return list<array{group_id: int, subject_id: int}>
     */
    public function classPairsFor(int $userId, int $academicYearId): array;
}
