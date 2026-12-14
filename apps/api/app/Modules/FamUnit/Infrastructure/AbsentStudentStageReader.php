<?php

namespace App\Modules\FamUnit\Infrastructure;

use App\Modules\FamUnit\Domain\StudentStageReader;
use Carbon\CarbonImmutable;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §7: el puerto de etapa cuando nadie lo implementa (sin `alum`). Falla en cerrado: no hay
 * alumnos ni etapas.
 */
final class AbsentStudentStageReader implements StudentStageReader
{
    public function studentsAmong(array $personIds): array
    {
        return [];
    }

    public function studentPersonIds(): array
    {
        return [];
    }

    public function stagesOn(array $studentPersonIds, CarbonImmutable $date): array
    {
        return [];
    }
}
