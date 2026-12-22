<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-21: la entidad de estructura cuyo borrado puede vetar un módulo. `Subject` (1.16-a, `RN-CALIF-29`) cubre además
 * la retirada de la asignatura de un grupo (`SubjectStructureDeletionVeto`).
 * `EducationLevel` (1.16-a, issue #897): la etapa, referenciada por la configuración de la evaluación.
 */
enum StructureEntity: string
{
    case Group = 'group';
    case Course = 'course';
    case Subject = 'subject';
    case EducationLevel = 'education_level';
}
