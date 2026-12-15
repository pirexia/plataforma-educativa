<?php

namespace App\Modules\Asistencia\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;

/**
 * REQ-ACAD/asistencia.md §3.2 (1.13-a2, `RN-ACAD-176`, `CA-ACAD-176`): veto de borrado de un **grupo** con pases de lista
 * vivos (precedente `RN-ALUM-26`, `EnrollmentStructureDeletionVeto`). No aplica a la sesión del horario: con pases se puede
 * borrar y el pase conserva la referencia y la asignatura (`OPEN-ACAD-53`, recomendación).
 *
 * Se ejecuta con la fila de `acad` bloqueada (`RN-CURSO-32`): una sola cuenta acotada al grupo (el índice `(tenant_id, academic_year_id,
 * group_id, roll_date)`, con salto de prefijo de PostgreSQL 18; `db-reviewer` lo confirma), sin bloquear filas de `asistencia`. No es una consulta de lectura con ámbito del actor: cuenta
 * todos los pases del centro. «Vivo» = `deleted_at IS NULL` (el borrado lógico del modelo excluye el resto).
 */
final class AttendanceRollGroupDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'asistencia';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::Group;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = AttendanceRoll::query()->where('group_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('attendance_rolls', $count) : null;
    }
}
