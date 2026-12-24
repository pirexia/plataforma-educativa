<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-53`, `OPEN-CALIF-32` A (ampliación aditiva, 1.17-a): los tutores de un grupo.
 * `TeachingMembership` va de usuario a grupos; esto va de grupo a usuarios. Solo filas vivas del centro actual, una
 * consulta, sin memoización.
 */
interface GroupTutorDirectory
{
    /**
     * Ids internos de usuario de las tutorías vivas del grupo, en el orden en que se asignaron. Un grupo pertenece a un
     * solo curso académico. Un grupo inexistente o de otro centro ⇒ lista vacía.
     *
     * @return list<int>
     */
    public function tutorUserIdsOf(int $groupId): array;
}
