<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ALUM/funcional.md §7.2: la matrícula `activa` de un alumno que cubre una fecha, sin exponer el modelo Eloquent
 * (INV-007). Todo son ids internos; `groupId` es nulo si la matrícula no tiene grupo.
 */
final readonly class CurrentEnrollment
{
    public function __construct(
        public int $academicYearId,
        public int $courseId,
        public int $educationLevelId,
        public ?int $groupId,
    ) {}
}
