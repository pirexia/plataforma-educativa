<?php

namespace App\Modules\Alum\Domain;

/**
 * §7.2 (1.13-a1): lo que un veto de matrícula puede mirar, solo ids internos (INV-007, ADR-029). `enrollmentId` es
 * nulo en el alta (aún no existe); `fromGroupId`/`toGroupId` solo se rellenan en `GroupChange` (`fromGroupId` nulo si
 * la matrícula no tenía grupo).
 */
final readonly class EnrollmentVetoContext
{
    public function __construct(
        public EnrollmentVetoCase $case,
        public ?int $enrollmentId,
        public int $studentId,
        public int $academicYearId,
        public int $courseId,
        public ?int $fromGroupId = null,
        public ?int $toGroupId = null,
    ) {}
}
