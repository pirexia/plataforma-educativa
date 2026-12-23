<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ALUM/funcional.md §7.2 (construida en `1.14c` con su primer consumidor, `ADR-048`; `ADR-092` (a)): quién es alumno.
 * «Alumno» es la persona con **faceta de alumno viva**, sin exigir matrícula. Ids internos, una consulta por llamada, sin
 * efectos, solo del centro actual (INV-001). Falla en cerrado: módulo `alum` no contratado, persona desconocida, borrada o
 * de otro centro ⇒ no aparece.
 */
interface StudentDirectory
{
    /**
     * @param  list<int>  $personIds
     * @return list<int> los de `$personIds` con faceta de alumno viva
     */
    public function studentPersonIdsAmong(array $personIds): array;

    /**
     * `ADR-094` D1: todas las personas con faceta de alumno viva del centro actual. Módulo `alum` no contratado ⇒ `[]`.
     *
     * @return list<int>
     */
    public function livingStudentPersonIds(): array;

    /**
     * REQ-CALIF (1.16-b, `OPEN-CALIF-31` = A; ampliación aditiva): ¿qué persona es la ficha de alumno de ese `public_id`?
     * Solo fichas vivas del centro actual; módulo `alum` no contratado, identificador desconocido, ficha borrada o de otro
     * centro ⇒ `null`. Sin ámbito de actor: quien lo consume autoriza con su propio permiso.
     */
    public function personIdOfStudent(string $publicId): ?int;
}
