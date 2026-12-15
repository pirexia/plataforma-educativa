<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ACAD/asistencia.md §8.2, §8.2.1 (1.13-b T1, `REQ-ACAD-003`, `RN-ACAD-182`): «matrículas por persona». Traduce personas
 * de alumno a sus matrículas, para los resolutores `unidad_familiar` de los módulos con datos por matrícula (`1.13-b`; la
 * consumen también `1.16-a` y `1.18-a1`, §8.2.1). Interfaz de **solo lectura** y aditiva: no cambia ninguna otra de `Alum\Domain`.
 *
 * Contrato: sin efectos, solo del centro actual (`INV-001`), **una consulta por llamada** (sin N+1), sin memoización entre
 * peticiones (una revocación de vínculo surte efecto en la petición siguiente, `RN-ACAD-183`). Sin ámbito de actor:
 * contrato interno, quien lo consume autoriza con su propio permiso. Falla en cerrado: módulo `alum` no contratado, persona
 * que no es alumno vivo o sin matrículas ⇒ no aparece.
 */
interface PersonEnrollmentDirectory
{
    /**
     * Matrículas **vivas** de esas personas de alumno, de **cualquier estado** (una dada de baja conserva sus marcas, `RN-ACAD-175`) y de cualquier curso académico, o solo del
     * indicado (id interno). Ordenadas por id de matrícula dentro de cada persona.
     *
     * @param  list<int>  $studentPersonIds  ids de persona de los alumnos
     * @param  int|null  $academicYearId  id interno del curso académico; `null` = todos
     * @return array<int, list<RosterEntry>> por id de persona del alumno; quien no tiene matrículas no aparece
     */
    public function enrollmentsOfPersons(array $studentPersonIds, ?int $academicYearId = null): array;
}
