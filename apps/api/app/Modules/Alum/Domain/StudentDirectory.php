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
}
