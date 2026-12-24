<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-CALIF/permisos.md §3.1 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-09`, `-35`, `ADR-063 §5.2`): pertenencia docente y
 * familiar proyectada sobre las evaluaciones de grupo. Es el fichero sancionado de `AR-10` que consultan los resolutores
 * de `evaluacion` y `calificacion` (los resolutores no consultan el modelo: delegan aquí, patrón `AttendanceScopeService`).
 *
 * Los ámbitos se evalúan con el curso académico **de la fila**: un grupo pertenece a un solo curso, así que «grupo de
 * `groupIdsFor(u, curso de la evaluación)`» es la unión sobre los cursos con evaluaciones de grupo. Sin asignación ⇒ nada.
 *
 * Memoiza por petición (`scoped()`): **nunca entre peticiones** (`ADR-044 §4.7`). La pertenencia familiar no se memoiza:
 * una revocación surte efecto en la petición siguiente.
 */
final class CalifScopeService
{
    /** @var array<string, list<int>> */
    private array $groupIdsMemo = [];

    /** @var array<string, list<array{group_id: int, subject_id: int}>> */
    private array $classPairsMemo = [];

    /** @var array<int, list<int>> por centro: la instancia puede sobrevivir a un cambio con `runFor` (issue #1068) */
    private array $yearIdsMemo = [];

    public function __construct(
        private readonly TeachingMembership $membership,
        private readonly FamilyMembership $family,
        private readonly TenantContext $tenant,
        private readonly PersonDirectory $people,
        private readonly PersonEnrollmentDirectory $personEnrollments,
    ) {}

    /** @return list<int> grupos de `groupIdsFor` (tutorías y asignaciones, `RN-ACAD-98`) */
    public function groupIdsOf(User $subject): array
    {
        $userId = (int) $subject->id;
        $key = $this->tenant->tenantId().':'.$userId;

        if (! isset($this->groupIdsMemo[$key])) {
            $ids = [];

            foreach ($this->yearIds() as $yearId) {
                foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                    $ids[$groupId] = $groupId;
                }
            }

            $this->groupIdsMemo[$key] = array_values($ids);
        }

        return $this->groupIdsMemo[$key];
    }

    /** @return list<array{group_id: int, subject_id: int}> pares de `classPairsFor` */
    public function classPairsOf(User $subject): array
    {
        $userId = (int) $subject->id;
        $key = $this->tenant->tenantId().':'.$userId;

        if (! isset($this->classPairsMemo[$key])) {
            $pairs = [];

            foreach ($this->yearIds() as $yearId) {
                foreach ($this->membership->classPairsFor($userId, $yearId) as $pair) {
                    $pairs["{$pair['group_id']}:{$pair['subject_id']}"] = $pair;
                }
            }

            $this->classPairsMemo[$key] = array_values($pairs);
        }

        return $this->classPairsMemo[$key];
    }

    /**
     * ¿Alcanza el sujeto las calificaciones de ese par (grupo, asignatura) por un ámbito de personal (`todos`, `grupo`,
     * `clase`)? Si no, solo puede llegar a ellas como familia.
     */
    public function reachesAsStaff(User $subject, PermissionDecision $decision, int $groupId, int $subjectId): bool
    {
        return $decision->isUnrestricted()
            || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->groupIdsOf($subject), true))
            || ($decision->hasScope(Scope::Clase) && in_array(
                ['group_id' => $groupId, 'subject_id' => $subjectId],
                $this->classPairsOf($subject),
                false,
            ));
    }

    /** ¿Alcanza la persona del sujeto a ese alumno por un vínculo **activo**? Sin memoización (`RN-CALIF-35`). */
    public function familyReaches(User $subject, int $studentPersonId): bool
    {
        $personId = $this->people->personIdForUser((int) $subject->id);

        return $personId !== null && in_array($studentPersonId, $this->family->studentPersonIdsReachedBy($personId), true);
    }

    /**
     * Matrículas de los alumnos que la persona del sujeto alcanza por un vínculo **activo** (`RN-CALIF-35`). Sin persona,
     * sin faceta de tutor, sin vínculos activos o con `fam_unit` descontratado ⇒ nada. Sin memoización.
     *
     * @return list<int>
     */
    public function familyEnrollmentIdsOf(User $subject): array
    {
        $personId = $this->people->personIdForUser((int) $subject->id);

        if ($personId === null) {
            return [];
        }

        $reached = $this->family->studentPersonIdsReachedBy($personId);

        if ($reached === []) {
            return [];
        }

        $ids = [];

        foreach ($this->personEnrollments->enrollmentsOfPersons($reached) as $entries) {
            foreach ($entries as $entry) {
                $ids[$entry->enrollmentId] = $entry->enrollmentId;
            }
        }

        return array_values($ids);
    }

    /**
     * Subconsulta (`SELECT id`) de las evaluaciones de grupo vivas de esos grupos.
     *
     * @param  list<int>  $groupIds
     * @return Builder<GroupEvaluation>
     */
    public function evaluationIdsInGroups(array $groupIds): Builder
    {
        return GroupEvaluation::query()->whereIn('group_id', $groupIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de las evaluaciones de grupo vivas de esos períodos de evaluación (`RN-CALIF-16`).
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $periodIds  subconsulta de ids de período
     * @return Builder<GroupEvaluation>
     */
    public function evaluationIdsOfPeriods(Builder $periodIds): Builder
    {
        return GroupEvaluation::query()->whereIn('evaluation_period_id', $periodIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de las evaluaciones de grupo vivas y `cerrada`, publicadas o no (historial, §14.2 P12).
     *
     * @return Builder<GroupEvaluation>
     */
    public function closedEvaluationIds(): Builder
    {
        return GroupEvaluation::query()->where('status', 'cerrada')->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de las evaluaciones de grupo vivas, `cerrada` y publicadas (`RN-CALIF-26`).
     *
     * @return Builder<GroupEvaluation>
     */
    public function publishedEvaluationIds(): Builder
    {
        return GroupEvaluation::query()->where('status', 'cerrada')->whereNotNull('published_at')->select('id');
    }

    /**
     * `OPEN-CALIF-34` = A (1.17-a): condición correlacionada con un boletín. Su evaluación de grupo está `cerrada` y
     * publicada **y** se emitió después del último cierre; el anterior a una corrección no lo ve la familia hasta reemitir.
     *
     * @param  string  $cardEvaluationColumn  columna cualificada `group_evaluation_id` del boletín
     * @param  string  $cardGeneratedColumn  columna cualificada `generated_at` del boletín
     * @return Builder<GroupEvaluation>
     */
    public function currentPublishedEvaluationFor(string $cardEvaluationColumn, string $cardGeneratedColumn): Builder
    {
        return GroupEvaluation::query()
            ->selectRaw('1')
            ->whereColumn('group_evaluations.id', $cardEvaluationColumn)
            ->where('group_evaluations.status', 'cerrada')
            ->whereNotNull('group_evaluations.published_at')
            ->whereColumn($cardGeneratedColumn, '>=', 'group_evaluations.closed_at');
    }

    /** @return list<int> cursos académicos con alguna evaluación de grupo viva del centro en curso */
    private function yearIds(): array
    {
        return $this->yearIdsMemo[$this->tenant->tenantId()] ??= array_values(array_map('intval', GroupEvaluation::query()->distinct()->pluck('academic_year_id')->all()));
    }
}
