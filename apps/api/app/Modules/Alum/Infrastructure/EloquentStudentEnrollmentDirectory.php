<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Acad\Domain\CourseDirectory;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use App\Modules\Alum\Domain\CurrentEnrollment;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\StudentEnrollmentDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\Modules\ModuleAvailability;
use Carbon\CarbonImmutable;

/**
 * INV-001: `TenantScope` y borrado lógico en alumnos y matrículas (consultas en sus servicios, `AR-10`); las fechas del curso y la etapa salen de las interfaces
 * públicas de `curso` y `acad` (INV-007), por lotes.
 */
final class EloquentStudentEnrollmentDirectory implements StudentEnrollmentDirectory
{
    public function __construct(
        private readonly ModuleAvailability $modules,
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollmentService,
        private readonly AcademicYearDirectory $years,
        private readonly CourseDirectory $courses,
    ) {}

    public function currentEnrollmentsFor(array $studentPersonIds, CarbonImmutable $date): array
    {
        if ($studentPersonIds === [] || ! $this->modules->isEnabled('alum')) {
            return [];
        }

        $personByStudent = $this->students->personIdsByStudentId($studentPersonIds);

        if ($personByStudent === []) {
            return [];
        }

        $day = $date->toDateString();
        $enrollments = $this->enrollmentService->activeEnrolledBy(array_keys($personByStudent), $day);

        $years = $this->years->findManyById(array_values($enrollments->map(static fn (Enrollment $e): int => (int) $e->academic_year_id)->unique()->all()));
        $covering = $enrollments->filter(static function (Enrollment $enrollment) use ($years, $day): bool {
            $year = $years[(int) $enrollment->academic_year_id] ?? null;

            return $year !== null && $year->startsOn->toDateString() <= $day && $day <= $year->endsOn->toDateString();
        });

        $courses = $this->courses->findManyById(array_values($covering->map(static fn (Enrollment $e): int => (int) $e->course_id)->unique()->all()));
        $result = [];

        // Los cursos académicos no se solapan (`RN-CURSO-05`): hay como mucho una por alumno. Si hubiera dos, gana la última.
        foreach ($covering as $enrollment) {
            $course = $courses[(int) $enrollment->course_id] ?? null;

            if ($course === null) {
                continue;
            }

            $result[$personByStudent[(int) $enrollment->student_id]] = new CurrentEnrollment(
                (int) $enrollment->academic_year_id,
                $course->id,
                $course->educationLevelId,
                $enrollment->group_id === null ? null : (int) $enrollment->group_id,
            );
        }

        return $result;
    }
}
