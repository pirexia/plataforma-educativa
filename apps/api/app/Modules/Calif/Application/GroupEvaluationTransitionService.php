<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md §4.5, `RN-CALIF-09`, `-22` a `-25`, §14.2 (P4, P6, P9, P10), 1.16-b: cierre, reapertura y
 * publicación de las evaluaciones de grupo y su registro. Fichero sancionado de `AR-10` (recurso `evaluacion`): lo que
 * sirve a un actor pasa por `ScopedQuery`.
 *
 * Bloqueos, en este orden fijo: curso (`FOR SHARE`) → evaluación de grupo (`FOR UPDATE`, que espera a los `PUT` en curso
 * y los siguientes lo esperan); en bloque, las evaluaciones por `id` ascendente. El estado se comprueba con el bloqueo
 * puesto y antes de contar pendientes.
 */
final class GroupEvaluationTransitionService
{
    public function __construct(
        private readonly CalifYears $years,
        private readonly GroupEvaluationService $evaluations,
        private readonly GradeService $grades,
        private readonly TeachingMembership $membership,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly ScopedQuery $scopedQuery,
        private readonly PermissionResolver $permissions,
        private readonly UserDirectory $users,
        private readonly CompetencyResultService $competencies,
        private readonly ReportCardValidationService $validations,
    ) {}

    /**
     * La evaluación de la ruta de una transición, con su ámbito comprobado **antes** de leer el cuerpo: el del permiso y,
     * sin `todos`, además la tutoría del grupo (`RN-CALIF-09`; las asignaciones docentes no bastan). Fuera ⇒ `404`.
     */
    public function actionable(string $publicId, User $actor, PermissionDecision $decision): GroupEvaluation
    {
        $evaluation = $this->evaluations->find($publicId, $actor, $decision);

        if (! $this->reachesForTutoring($evaluation, $actor, $decision)) {
            throw ApiException::notFound();
        }

        return $evaluation;
    }

    /** `RN-CALIF-23`: `abierta → cerrada`; con pendientes exige `$confirmMissing`. */
    public function close(GroupEvaluation $found, bool $confirmMissing, User $actor): GroupEvaluation
    {
        return $this->locked($found, function (GroupEvaluation $evaluation) use ($confirmMissing, $actor): GroupEvaluation {
            if ($evaluation->status !== 'abierta') {
                throw CalifErrors::conflict('calif.conflict.already_closed');
            }

            $missing = $this->grades->pendingCount($evaluation);

            // `RN-CALIF-96`: las competencias sin valorar piden la misma confirmación; solo recuentos.
            $competencies = $this->competencies->pendingCount($evaluation);

            if (! $confirmMissing && $missing > 0) {
                throw CalifErrors::conflict('calif.conflict.missing_grades', ['missing' => $missing] + ($competencies > 0 ? ['missing_competencies' => $competencies] : []));
            }

            if (! $confirmMissing && $competencies > 0) {
                throw CalifErrors::conflict('calif.conflict.missing_competencies', ['missing_competencies' => $competencies]);
            }

            $at = now();
            $evaluation->fill(['status' => 'cerrada', 'closed_at' => $at, 'closed_by' => $actor->id])->save();
            $this->record($evaluation, 'cierre', $actor, ['occurred_at' => $at, 'missing_grades' => $missing]);

            return $evaluation;
        });
    }

    /** `RN-CALIF-25`: `cerrada → abierta`; si estaba publicada, retira la publicación (dos filas, P10). */
    public function reopen(GroupEvaluation $found, string $reason, User $actor): GroupEvaluation
    {
        return $this->locked($found, function (GroupEvaluation $evaluation) use ($reason, $actor): GroupEvaluation {
            if ($evaluation->status !== 'cerrada') {
                throw CalifErrors::conflict('calif.conflict.not_closed');
            }

            $published = $evaluation->published_at !== null;
            $at = now();
            $evaluation->fill(['status' => 'abierta', 'closed_at' => null, 'closed_by' => null, 'published_at' => null, 'published_by' => null])->save();
            $this->record($evaluation, 'reapertura', $actor, ['occurred_at' => $at, 'reason' => $reason]);

            if ($published) {
                $this->record($evaluation, 'retirada_publicacion', $actor, ['occurred_at' => $at]);
            }

            return $evaluation;
        });
    }

    /**
     * `RN-CALIF-24`: solo una `cerrada`; publicar una publicada no escribe. `RN-CALIF-59`, P4: con boletines vigentes
     * pendientes de validar, `409 report_cards_not_validated`; sin boletines emitidos sí se publica.
     */
    public function publish(GroupEvaluation $found, User $actor): GroupEvaluation
    {
        return $this->locked($found, function (GroupEvaluation $evaluation) use ($actor): GroupEvaluation {
            if ($evaluation->status !== 'cerrada') {
                throw CalifErrors::conflict('calif.conflict.not_closed');
            }

            if ($evaluation->published_at === null) {
                $pending = $this->validations->pendingCount($evaluation);

                if ($pending > 0) {
                    throw CalifErrors::conflict('calif.conflict.report_cards_not_validated', ['count' => $pending]);
                }

                $this->markPublished($evaluation, $actor);
            }

            return $evaluation;
        });
    }

    /**
     * `RN-CALIF-24`, en bloque: publica las `cerrada` sin publicar del período. P4: las que tienen boletines vigentes sin
     * validar se omiten y se cuentan en `not_validated`.
     *
     * @return array{published: int, already_published: int, still_open: int, not_validated: int}
     */
    public function publishPeriod(string $periodPublicId, User $actor, PermissionDecision $decision): array
    {
        $period = EvaluationPeriod::query()->where('public_id', $periodPublicId)->firstOrFail();
        $this->years->forRow((int) $period->academic_year_id, $actor);

        return DB::transaction(function () use ($period, $actor, $decision): array {
            $this->lockWritableYear((int) $period->academic_year_id);

            $evaluations = $this->scopedQuery->constrain(GroupEvaluation::query(), 'evaluacion', $decision, $actor)
                ->where('evaluation_period_id', $period->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $counts = ['published' => 0, 'already_published' => 0, 'still_open' => 0, 'not_validated' => 0];

            foreach ($evaluations as $evaluation) {
                if ($evaluation->status !== 'cerrada') {
                    $counts['still_open']++;
                } elseif ($evaluation->published_at !== null) {
                    $counts['already_published']++;
                } elseif ($this->validations->pendingCount($evaluation) > 0) {
                    $counts['not_validated']++;
                } else {
                    $this->markPublished($evaluation, $actor);
                    $counts['published']++;
                }
            }

            return $counts;
        });
    }

    /**
     * api.md §3.1: registro de la evaluación, del más reciente al más antiguo. El motivo y el actor solo salen para quien
     * puede reabrir **esa** evaluación (`evaluacion.aprobar`, funcional.md §14.2 P9).
     *
     * @return array{page: LengthAwarePaginator<int, GroupEvaluationTransition>, detailed: bool, actors: array<int, string>}
     */
    public function history(string $publicId, int $perPage, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->find($publicId, $actor, $decision);
        $page = GroupEvaluationTransition::query()
            ->where('group_evaluation_id', $evaluation->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $detailed = $this->approvable([$evaluation], $actor)[(int) $evaluation->id];
        $actors = $detailed
            ? $this->users->displayNamesByIds(array_values(array_unique(array_map(static fn (GroupEvaluationTransition $t): int => (int) $t->actor_id, $page->items()))))
            : [];

        return ['page' => $page, 'detailed' => $detailed, 'actors' => $actors];
    }

    /**
     * H3 (`interfaz-1.16-d.md §3`): sobre cuáles de esas evaluaciones, ya visibles para el actor, admitiría él un cierre o
     * una reapertura (`evaluacion.aprobar` y `RN-CALIF-09`). No mira estado ni curso.
     *
     * @param  list<GroupEvaluation>  $evaluations
     * @return array<int, bool> por id interno de evaluación
     */
    public function approvable(array $evaluations, User $actor): array
    {
        return $this->permittedOn($evaluations, $actor, 'evaluacion.aprobar');
    }

    /**
     * P9 (`boletines-1.17-b.md §4`): sobre cuáles puede el actor emitir boletines (`boletin.crear`) y validarlos
     * (`boletin.firmar`), con la misma regla de ámbito que al escribir. Como `can_approve`, no mira estado ni curso.
     *
     * @param  list<GroupEvaluation>  $evaluations
     * @return array<int, array{issue: bool, validate: bool}> por id interno de evaluación
     */
    public function reportCardActions(array $evaluations, User $actor): array
    {
        $issue = $this->permittedOn($evaluations, $actor, 'boletin.crear');
        $validate = $this->permittedOn($evaluations, $actor, 'boletin.firmar');
        $result = [];

        foreach ($evaluations as $evaluation) {
            $id = (int) $evaluation->id;
            $result[$id] = ['issue' => $issue[$id], 'validate' => $validate[$id]];
        }

        return $result;
    }

    /**
     * @param  list<GroupEvaluation>  $evaluations
     * @return array<int, bool> por id interno de evaluación
     */
    private function permittedOn(array $evaluations, User $actor, string $permission): array
    {
        $decision = $this->permissions->decide($actor, $permission);
        $result = [];

        foreach ($evaluations as $evaluation) {
            $result[(int) $evaluation->id] = $decision->permitted && $this->reachesForTutoring($evaluation, $actor, $decision);
        }

        return $result;
    }

    /** `RN-CALIF-09`: `todos`, o `grupo` sobre un grupo tutorizado. Se mira el ámbito, nunca el rol (`AR-08`). */
    private function reachesForTutoring(GroupEvaluation $evaluation, User $actor, PermissionDecision $decision): bool
    {
        return $decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo) && in_array(
            (int) $evaluation->group_id,
            $this->membership->tutoredGroupIdsFor((int) $actor->id, (int) $evaluation->academic_year_id),
            true,
        ));
    }

    /**
     * @param  Closure(GroupEvaluation): GroupEvaluation  $write  recibe la fila bloqueada `FOR UPDATE`
     */
    private function locked(GroupEvaluation $found, Closure $write): GroupEvaluation
    {
        return DB::transaction(function () use ($found, $write): GroupEvaluation {
            $this->lockWritableYear((int) $found->academic_year_id);

            return $write(GroupEvaluation::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail());
        });
    }

    private function lockWritableYear(int $academicYearId): void
    {
        $year = $this->sharedLock->lockForShareById($academicYearId) ?? throw ApiException::notFound();

        if ($year->isReadOnly()) {
            throw new AcademicYearReadOnlyException($year);
        }
    }

    private function markPublished(GroupEvaluation $evaluation, User $actor): void
    {
        $at = now();
        $evaluation->fill(['published_at' => $at, 'published_by' => $actor->id])->save();
        $this->record($evaluation, 'publicacion', $actor, ['occurred_at' => $at]);
    }

    /** @param  array<string, mixed>  $values */
    private function record(GroupEvaluation $evaluation, string $kind, User $actor, array $values): void
    {
        GroupEvaluationTransition::create($values + [
            'academic_year_id' => $evaluation->academic_year_id,
            'group_evaluation_id' => $evaluation->id,
            'kind' => $kind,
            'actor_id' => $actor->id,
        ]);
    }
}
