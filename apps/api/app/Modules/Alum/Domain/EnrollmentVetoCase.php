<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ALUM/funcional.md §7.2, REQ-ACAD/asistencia.md §8.2.1 (1.13-a1): los casos del registro único de vetos de
 * `alum`. `Annulment` = anulación (`DELETE`, `RN-ALUM-25`); `Creation` = alta de matrícula; `GroupChange` = cambio de
 * grupo, incluida la asignación de un primer grupo a una matrícula que no lo tiene (`RN-INF-06`).
 */
enum EnrollmentVetoCase: string
{
    case Annulment = 'annulment';
    case Creation = 'creation';
    case GroupChange = 'group_change';
}
