<?php

namespace App\Modules\Calif\Application;

use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-33`, `RN-CALIF-22`, §14.2 P4: la secuencia común de todo `PUT` de una clase
 * (calificaciones, elementos y notas de elemento). Orden fijo: curso (`FOR SHARE`) → grupo (`FOR SHARE`, con la asignatura
 * revalidada, issue #976) → evaluación de grupo (`FOR SHARE`) → estado → aviso de transacción por (evaluación de grupo,
 * asignatura) → asignación de escala aplicada (`FOR SHARE`) → escala (`FOR SHARE`) → matrículas del cuerpo (`FOR SHARE`,
 * issue #975). Sin escala vigente ⇒ `409 scale_not_assigned`.
 */
final class ClassWriteSequence
{
    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly ScaleResolver $scaleResolver,
        private readonly GradingScaleDirectory $scales,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly TenantContext $tenant,
        private readonly GroupDirectory $groups,
        private readonly SubjectDirectory $subjects,
        private readonly EnrollmentRoster $roster,
    ) {}

    /**
     * @template TResult
     *
     * @param  array{evaluation: GroupEvaluation, subject: SubjectSummary}  $class
     * @param  Closure(GroupEvaluation, GradingScaleSummary): TResult  $write
     * @param  list<mixed>  $items  cuerpo del `PUT`: se bloquean las matrículas que nombre en `enrollment`
     * @return TResult
     */
    public function run(array $class, Closure $write, array $items = []): mixed
    {
        $found = $class['evaluation'];
        $subject = $class['subject'];

        return DB::transaction(function () use ($found, $subject, $write, $items) {
            $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            // Issue #976: retirar asignaturas toma el grupo `FOR UPDATE`; la asignatura se revalida ya dentro.
            $this->groups->lockAliveForShare((int) $found->group_id) ?? throw ApiException::notFound();
            self::assertTaught($this->subjects, (int) $found->group_id, $subject);

            $evaluation = $this->evaluations->lockForGrading((int) $found->id);

            if ($evaluation->status !== 'abierta') {
                throw CalifErrors::conflict('calif.conflict.evaluation_closed');
            }

            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["calif-grades:{$this->tenant->tenantId()}:{$evaluation->id}:{$subject->id}"]);

            $assignment = $this->scaleResolver->lockApplied($this->evaluations->educationLevelOf($evaluation), $subject->id);
            $scale = $assignment === null ? null : $this->scales->lockAliveForShare((int) $assignment->grading_scale_id);

            if ($scale === null) {
                throw CalifErrors::conflict('calif.conflict.scale_not_assigned');
            }

            // Issue #975: que ninguna matrícula se anule entre la validación y la escritura.
            $this->roster->lockForShare(array_values(array_filter(
                array_map(static fn (mixed $item): mixed => is_array($item) ? ($item['enrollment'] ?? null) : null, $items),
                'is_string',
            )));

            return $write($evaluation, $scale);
        });
    }

    /** `RN-CALIF-30`: la asignatura debe cursarla el grupo. */
    public static function assertTaught(SubjectDirectory $subjects, int $groupId, SubjectSummary $subject): void
    {
        $taken = array_map(static fn (SubjectSummary $s): int => $s->id, $subjects->subjectsOfGroup($groupId));

        if (! in_array($subject->id, $taken, true)) {
            throw CalifErrors::invalid('subject', 'calif.validation.subject_not_in_group');
        }
    }
}
