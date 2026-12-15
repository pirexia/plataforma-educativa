<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/asistencia.md §8.2 (1.13-a1, `REQ-ACAD-003`): una sesión viva del horario sin exponer el modelo Eloquent
 * (INV-007). Todo son ids internos salvo `publicId`. `subgroupId` es nulo si la asignación de la sesión es al grupo
 * entero; `groupId` es siempre el grupo (un subgrupo se proyecta sobre su grupo, `RN-ACAD-98`). `startsAt` y `endsAt`
 * son hora civil del centro (`HH:MM:SS`). `occursOnDate` responde a «¿ocurre en la fecha consultada?» (`RN-ACAD-165`):
 * el día de la semana de su franja coincide y su marco es el vigente ese día (`RN-ACAD-141`).
 */
final readonly class TimetableSessionSummary
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $academicYearId,
        public int $userId,
        public int $groupId,
        public ?int $subgroupId,
        public int $subjectId,
        public int $weekday,
        public string $startsAt,
        public string $endsAt,
        public int $frameId,
        public string $frameType,
        public bool $occursOnDate,
    ) {}
}
