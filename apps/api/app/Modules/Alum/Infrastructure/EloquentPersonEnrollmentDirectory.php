<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Alum\Domain\RosterEntry;
use App\Support\Modules\ModuleAvailability;

/**
 * REQ-ACAD/asistencia.md §8.2.1 (1.13-b T1), INV-001: `TenantScope` y borrado lógico en alumnos y matrículas (consultas en
 * sus servicios, `AR-10`). Dos consultas por llamada, con independencia del número de personas. Sin ámbito de actor.
 */
final class EloquentPersonEnrollmentDirectory implements PersonEnrollmentDirectory
{
    public function __construct(
        private readonly ModuleAvailability $modules,
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollments,
    ) {}

    public function enrollmentsOfPersons(array $studentPersonIds, ?int $academicYearId = null): array
    {
        if ($studentPersonIds === [] || ! $this->modules->isEnabled('alum')) {
            return [];
        }

        $personByStudent = $this->students->personIdsByStudentId($studentPersonIds);

        if ($personByStudent === []) {
            return [];
        }

        $result = [];

        foreach ($this->enrollments->aliveOfStudents(array_keys($personByStudent), $academicYearId) as $enrollment) {
            /** @var Enrollment $enrollment */
            $personId = $personByStudent[(int) $enrollment->student_id];
            $result[$personId][] = new RosterEntry((int) $enrollment->id, (string) $enrollment->public_id, $personId);
        }

        return $result;
    }
}
