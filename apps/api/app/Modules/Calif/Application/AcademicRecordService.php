<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\Api\ApiException;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Support\Collection;

/**
 * REQ-CALIF/funcional.md §4.6, §14.2 P12, api.md §3.1 (1.16-b, `REQ-CALIF-003`): historial académico de un alumno.
 * Calificaciones de evaluaciones `cerrada` (para la familia, además publicadas: lo impone su resolutor), agrupadas por
 * curso académico, matrícula y evaluación. Fichero sancionado de `AR-10` (recurso `calificacion`).
 *
 * Quien no alcanza al alumno recibe el mismo `404` que por uno inexistente, sin fila `read`; quien lo alcanza sin nada que
 * ver, `200` con lista vacía. Un curso `cerrado`/`archivado` sin `curso_historico.leer` no aparece (pedido expresamente,
 * `404`). Toda respuesta deja **una** fila `read` sin valores, antes de devolver (`RN-CALIF-08`).
 */
final class AcademicRecordService
{
    public function __construct(
        private readonly StudentDirectory $students,
        private readonly PersonEnrollmentDirectory $personEnrollments,
        private readonly CalifScopeService $scope,
        private readonly CalifYears $years,
        private readonly GroupEvaluationService $evaluations,
        private readonly AcademicYearDirectory $academicYears,
        private readonly SubjectDirectory $subjects,
        private readonly GradingScaleDirectory $scales,
        private readonly GroupDirectory $groups,
        private readonly PersonDirectory $people,
        private readonly ScopedQuery $scopedQuery,
        private readonly AuditRecorder $audit,
        private readonly CompetencyResultService $competencies,
    ) {}

    /**
     * @return array{scales: array<int, GradingScaleSummary>, academic_years: list<array{academic_year: string, academic_year_code: string, enrollments: list<array{enrollment: string, evaluations: list<array{evaluation: GroupEvaluation, evaluation_period: array{public_id: string, position: int, kind: string, name_translations: array<string, string>}, group: string|null, group_name: string|null, staff: bool, grades: list<array{subject: SubjectSummary, grade: Grade}>}>}>}>}
     */
    public function record(string $studentPublicId, ?string $academicYearPublicId, User $actor, PermissionDecision $decision): array
    {
        $personId = $this->students->personIdOfStudent($studentPublicId) ?? throw ApiException::notFound();
        $enrollments = [];

        foreach ($this->personEnrollments->enrollmentsOfPersons([$personId])[$personId] ?? [] as $entry) {
            $enrollments[$entry->enrollmentId] = $entry;
        }

        $reachable = fn () => $this->scopedQuery->constrain(Grade::query(), 'calificacion', $decision, $actor)
            ->whereIn('enrollment_id', array_keys($enrollments));

        // §14.2 P12: con `todos` basta ser alumno vivo; la familia, su vínculo activo; `grupo` y `clase`, alguna
        // calificación viva del alumno a su alcance (de cualquier evaluación).
        $reached = $decision->isUnrestricted()
            || ($decision->hasScope(Scope::UnidadFamiliar) && $this->scope->familyReaches($actor, $personId))
            || ($enrollments !== [] && $reachable()->exists());

        if (! $reached) {
            throw ApiException::notFound();
        }

        $year = $academicYearPublicId === null ? null : $this->years->forListing($academicYearPublicId, $actor);

        $grades = $enrollments === [] ? new Collection : $reachable()
            ->whereIn('group_evaluation_id', $this->scope->closedEvaluationIds())
            ->when($year !== null, fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderBy('id')
            ->get()
            ->toBase();

        // `1.16-c2` (`RN-CALIF-95`): también las evaluaciones publicadas en las que solo tiene competencias.
        $evaluated = array_values(array_filter(
            $this->competencies->publishedEvaluationsOf(array_keys($enrollments), $actor),
            static fn (array $row): bool => $year === null || $row['academic_year_id'] === $year->id,
        ));

        // Un curso cerrado que el actor no puede leer simplemente no aparece (`CA-CALIF-042`).
        $readable = [];

        foreach ($grades->pluck('academic_year_id')->concat(array_column($evaluated, 'academic_year_id'))->unique() as $yearId) {
            if ($this->years->isReadable((int) $yearId, $actor)) {
                $readable[(int) $yearId] = true;
            }
        }

        $grades = $grades->filter(static fn (Grade $g): bool => isset($readable[(int) $g->academic_year_id]))->values();

        $evaluated = array_values(array_filter($evaluated, static fn (array $row): bool => isset($readable[$row['academic_year_id']])));

        if ($grades->count() > GradeService::MAX_CELLS) {
            throw CalifErrors::invalid('academic_year', 'calif.validation.view_too_large');
        }

        [$tree, $staffCount] = $this->tree($grades, $evaluated, $enrollments, array_keys($readable), $actor, $decision);
        $this->recordRead($personId, $grades->count(), $staffCount, $decision);

        return [
            'scales' => $this->scales->findManyById(array_values(array_unique($grades->map(static fn (Grade $g): int => (int) $g->grading_scale_id)->all()))),
            'academic_years' => $tree,
        ];
    }

    /**
     * @param  Collection<int, Grade>  $grades
     * @param  list<array{academic_year_id: int, enrollment_id: int, group_evaluation_id: int}>  $evaluated  con competencias
     * @param  array<int, RosterEntry>  $enrollments
     * @param  list<int>  $yearIds
     * @return array{0: list<array{academic_year: string, academic_year_code: string, enrollments: list<array{enrollment: string, evaluations: list<array{evaluation: GroupEvaluation, evaluation_period: array{public_id: string, position: int, kind: string, name_translations: array<string, string>}, group: string|null, group_name: string|null, staff: bool, grades: list<array{subject: SubjectSummary, grade: Grade}>}>}>}>, 1: int} el árbol y las celdas alcanzadas como personal
     */
    private function tree(Collection $grades, array $evaluated, array $enrollments, array $yearIds, User $actor, PermissionDecision $decision): array
    {
        $years = $this->academicYears->findManyById($yearIds);
        $evaluations = $this->evaluations->findManyById(array_values(array_unique([
            ...$grades->map(static fn (Grade $g): int => (int) $g->group_evaluation_id)->all(),
            ...array_column($evaluated, 'group_evaluation_id'),
        ])));
        $periods = $this->evaluations->periodsById(array_values(array_unique(array_map(static fn (GroupEvaluation $e): int => (int) $e->evaluation_period_id, $evaluations))));
        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (GroupEvaluation $e): int => (int) $e->group_id, $evaluations))));
        $subjects = $this->subjects->findManyById(array_values($grades->map(static fn (Grade $g): int => (int) $g->subject_id)->unique()->all()));

        $byYear = [];

        foreach ($grades as $grade) {
            $byYear[(int) $grade->academic_year_id][(int) $grade->enrollment_id][(int) $grade->group_evaluation_id][] = $grade;
        }

        foreach ($evaluated as $row) {
            $byYear[$row['academic_year_id']][$row['enrollment_id']][$row['group_evaluation_id']] ??= [];
        }

        // El curso más reciente primero.
        uksort($byYear, static fn (int $a, int $b): int => [$years[$b]->startsOn, $b] <=> [$years[$a]->startsOn, $a]);

        $tree = [];
        $staffCount = 0;

        foreach ($byYear as $yearId => $byEnrollment) {
            ksort($byEnrollment);
            $enrollmentRows = [];

            foreach ($byEnrollment as $enrollmentId => $byEvaluation) {
                uksort($byEvaluation, static fn (int $a, int $b): int => [$periods[(int) $evaluations[$a]->evaluation_period_id]['position'], $a]
                    <=> [$periods[(int) $evaluations[$b]->evaluation_period_id]['position'], $b]);
                $evaluationRows = [];

                foreach ($byEvaluation as $evaluationId => $cells) {
                    $evaluation = $evaluations[$evaluationId];
                    $staff = 0;

                    foreach ($cells as $grade) {
                        $staff += (int) $this->scope->reachesAsStaff($actor, $decision, (int) $evaluation->group_id, (int) $grade->subject_id);
                    }

                    $staffCount += $staff;
                    usort($cells, static fn (Grade $a, Grade $b): int => [$subjects[(int) $a->subject_id]->code, (int) $a->subject_id]
                        <=> [$subjects[(int) $b->subject_id]->code, (int) $b->subject_id]);

                    $evaluationRows[] = [
                        'evaluation' => $evaluation,
                        'evaluation_period' => $periods[(int) $evaluation->evaluation_period_id],
                        'group' => ($groups[(int) $evaluation->group_id] ?? null)?->publicId,
                        'group_name' => ($groups[(int) $evaluation->group_id] ?? null)?->name,
                        'staff' => $staff > 0,
                        'grades' => array_map(static fn (Grade $g): array => ['subject' => $subjects[(int) $g->subject_id], 'grade' => $g], $cells),
                    ];
                }

                $enrollmentRows[] = ['enrollment' => $enrollments[$enrollmentId]->publicId, 'evaluations' => $evaluationRows];
            }

            $tree[] = ['academic_year' => $years[$yearId]->publicId, 'academic_year_code' => $years[$yearId]->code, 'enrollments' => $enrollmentRows];
        }

        return [$tree, $staffCount];
    }

    /** Una fila por consulta, con el alumno como referencia y recuentos; nunca valores (api.md §2.2 y §3.1). */
    private function recordRead(int $personId, int $entries, int $staffEntries, PermissionDecision $decision): void
    {
        $familyEntries = $entries - $staffEntries;
        $mixed = $staffEntries > 0 && $familyEntries > 0;
        // Sin celdas no hay de dónde deducirlo: es consulta familiar si el sujeto no tiene ningún ámbito de personal.
        $onlyFamily = $entries > 0 ? $staffEntries === 0 : ! ($decision->isUnrestricted() || $decision->hasScope(Scope::Grupo) || $decision->hasScope(Scope::Clase));

        $this->audit->recordRead('person', $personId, $this->people->refsByIds([$personId])[$personId]->publicId ?? null, array_filter(
            [
                'purpose' => match (true) {
                    $mixed => GradeService::PURPOSE_MIXED,
                    $onlyFamily => GradeService::PURPOSE_FAMILY,
                    default => GradeService::PURPOSE_STAFF,
                },
                'purposes' => $mixed ? [GradeService::PURPOSE_STAFF => $staffEntries, GradeService::PURPOSE_FAMILY => $familyEntries] : null,
                'entries' => $entries,
            ],
            static fn ($v): bool => $v !== null,
        ));
    }
}
