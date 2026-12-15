<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ALUM/funcional.md §7.2, REQ-ACAD/asistencia.md §8.2 (1.13-a1): una matrícula de la lista de un grupo, sin exponer
 * el modelo Eloquent (INV-007). Ids internos salvo `publicId`; `studentPersonId` es el id de persona del alumno (el
 * consumidor resuelve el nombre con `PersonDirectory`).
 */
final readonly class RosterEntry
{
    public function __construct(
        public int $enrollmentId,
        public string $publicId,
        public int $studentPersonId,
    ) {}
}
