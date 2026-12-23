<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-INF/funcional.md §13.2.2 punto 1 (1.18-a2): una matrícula **ya guardada** ha entrado en un grupo. Solo ids internos
 * (INV-007, ADR-029). `fromGroupId` es nulo en el alta y en la asignación del primer grupo.
 */
final readonly class EnrollmentPlacement
{
    public function __construct(
        public int $enrollmentId,
        public int $studentId,
        public int $academicYearId,
        public int $courseId,
        public ?int $fromGroupId,
        public int $toGroupId,
    ) {}
}
