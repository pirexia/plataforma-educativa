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
}
