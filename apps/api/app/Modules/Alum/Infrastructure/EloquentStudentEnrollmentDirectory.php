<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Acad\Domain\CourseDirectory;
use App\Modules\Alum\Domain\CurrentEnrollment;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\Models\Student;
use App\Modules\Alum\Domain\StudentEnrollmentDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\Modules\ModuleAvailability;
use Carbon\CarbonImmutable;

/**
 * INV-001: `TenantScope` y borrado lógico en alumnos y matrículas; las fechas del curso y la etapa salen de las interfaces
 * públicas de `curso` y `acad` (INV-007), por lotes.
 */
final class EloquentStudentEnrollmentDirectory implements StudentEnrollmentDirectory
{
    public function __construct(
        private readonly ModuleAvailability $modules,
        private readonly AcademicYearDirectory $years,
        private readonly CourseDirectory $courses,
    ) {}

    public function currentEnrollmentsFor(array $studentPersonIds, CarbonImmutable $date): array
    {
        if ($studentPersonIds === [] || ! $this->modules->isEnabled('alum')) {
            return [];
        }

        /** @var array<int, int> $personByStudent */
        $personByStudent = Student::query()
            ->whereIn('person_id', array_values(array_unique($studentPersonIds)))
            ->pluck('person_id', 'id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($personByStudent === []) {
            return [];
        }

        $day = $date->toDateString();
        $enrollments = Enrollment::query()
            ->whereIn('student_id', array_keys($personByStudent))
            ->where('status', 'activa')
            ->whereDate('enrolled_on', '<=', $day)
            ->orderBy('enrolled_on')
            ->orderBy('id')
            ->get();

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
