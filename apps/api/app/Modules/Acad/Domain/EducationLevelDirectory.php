<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §7, REQ-INF/funcional.md §7.5 (`ADR-048`: primer consumidor, el puerto de etapa de `alum`;
 * `1.18-a1` la reutiliza). Misma forma que `CourseDirectory`: solo filas vivas del centro actual (INV-001); un id de otro
 * centro, borrado o inexistente no aparece. Sin efectos.
 */
interface EducationLevelDirectory
{
    /**
     * Una sola consulta (los ya memoizados en la petición no se vuelven a pedir).
     *
     * @param  list<int>  $ids
     * @return array<int, EducationLevelSummary> por id interno
     */
    public function findManyById(array $ids): array;

    /** REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): la etapa viva de ese `public_id`, o `null`. */
    public function findByPublicId(string $publicId): ?EducationLevelSummary;

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): como `GroupDirectory::lockAliveForShare()`. Quien vaya a
     * referenciar la etapa y además otra fila suya la bloquea **primero** (orden de `acad`: etapa → período lectivo).
     *
     * @throws \LogicException si no hay una transacción abierta
     */
    public function lockAliveForShare(int $id): ?EducationLevelSummary;
}
