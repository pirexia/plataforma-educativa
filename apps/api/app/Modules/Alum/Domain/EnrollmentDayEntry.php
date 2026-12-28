<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-INF/funcional.md §13.3.2 punto 1 (1.18-b): una matrícula vista en una fecha, sin exponer el modelo Eloquent (INV-007)
 * y sin nombres. Ids internos salvo `publicId` y `studentPublicId` (el de la **ficha de alumno**). `groupId` es el grupo de
 * **hoy** (§13.3.2 punto 3) y es nulo sin grupo asignado.
 */
final readonly class EnrollmentDayEntry
{
    public function __construct(
        public int $enrollmentId,
        public string $publicId,
        public int $academicYearId,
        public ?int $groupId,
        public bool $occupiesPlace,
        public int $studentPersonId,
        public string $studentPublicId,
    ) {}
}
