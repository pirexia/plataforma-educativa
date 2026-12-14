<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Alum\Domain\CurrentEnrollment;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Alum\Domain\StudentEnrollmentDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\FamUnit\Domain\StudentStageReader;
use Carbon\CarbonImmutable;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §7: la implementación de `alum` del puerto de `fam_unit`. La etapa es la de la matrícula
 * activa que cubre la fecha; de un curso académico de solo lectura no sale etapa (§6, «Curso académico cerrado»: pertenece a
 * un curso abierto o no existe). El fallo en cerrado sin `alum` lo hereda de `StudentEnrollmentDirectory`.
 */
final class EnrollmentStudentStageReader implements StudentStageReader
{
    public function __construct(
        private readonly StudentEnrollmentDirectory $enrollments,
        private readonly EducationLevelDirectory $levels,
        private readonly AcademicYearDirectory $years,
        private readonly StudentDirectory $students,
    ) {}

    public function studentsAmong(array $personIds): array
    {
        return $this->students->studentPersonIdsAmong($personIds);
    }

    public function studentPersonIds(): array
    {
        return $this->students->livingStudentPersonIds();
    }

    public function stagesOn(array $studentPersonIds, CarbonImmutable $date): array
    {
        $current = $this->enrollments->currentEnrollmentsFor($studentPersonIds, $date);

        if ($current === []) {
            return [];
        }

        $years = $this->years->findManyById(array_values(array_unique(array_map(static fn (CurrentEnrollment $e): int => $e->academicYearId, $current))));
        $levels = $this->levels->findManyById(array_values(array_unique(array_map(static fn (CurrentEnrollment $e): int => $e->educationLevelId, $current))));
        $stages = [];

        foreach ($current as $personId => $enrollment) {
            $year = $years[$enrollment->academicYearId] ?? null;
            $level = $levels[$enrollment->educationLevelId] ?? null;

            if ($year !== null && ! $year->isReadOnly() && $level !== null) {
                $stages[$personId] = $level->stage;
            }
        }

        return $stages;
    }
}
