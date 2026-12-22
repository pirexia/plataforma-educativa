<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-CALIF-29 (1.16-a, ampliación aditiva de `RN-ACAD-21`): veto de asignatura (`appliesTo()` =
 * `StructureEntity::Subject`) que además distingue en qué grupo se retira. `check(int $subjectId)` responde al borrado de
 * la asignatura; `checkGroupRemoval()`, a su retirada de un grupo (`PUT /groups/{id}/subjects`), para que las
 * referencias de otro grupo no la impidan. Un veto de asignatura que no la implementa se consulta con `check()` en los
 * dos casos (falla en cerrado). Mismas condiciones: acotado y sin bloquear filas de otros módulos.
 */
interface SubjectStructureDeletionVeto extends StructureDeletionVeto
{
    public function checkGroupRemoval(int $subjectId, int $groupId): ?VetoFailure;
}
