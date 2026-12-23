<?php

namespace App\Modules\Calif\Application;

use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-33`, `RN-CALIF-22`, §14.2 P4: la secuencia común de todo `PUT` de una clase
 * (calificaciones, elementos y notas de elemento). Orden fijo: curso (`FOR SHARE`) → evaluación de grupo (`FOR SHARE`) →
 * estado → aviso de transacción por (evaluación de grupo, asignatura) → asignación de escala aplicada (`FOR SHARE`) →
 * escala (`FOR SHARE`). Sin escala vigente ⇒ `409 scale_not_assigned`.
 */
final class ClassWriteSequence
{
    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly ScaleResolver $scaleResolver,
        private readonly GradingScaleDirectory $scales,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @template TResult
     *
     * @param  array{evaluation: GroupEvaluation, subject: SubjectSummary}  $class
     * @param  Closure(GroupEvaluation, GradingScaleSummary): TResult  $write
     * @return TResult
     */
    public function run(array $class, Closure $write): mixed
    {
        $found = $class['evaluation'];
        $subject = $class['subject'];

        return DB::transaction(function () use ($found, $subject, $write) {
            $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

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

            return $write($evaluation, $scale);
        });
    }
}
