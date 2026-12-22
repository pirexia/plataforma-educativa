<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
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
    /** @var array<int, list<int>> */
    private array $groupIdsMemo = [];

    /** @var array<int, list<array{group_id: int, subject_id: int}>> */
    private array $classPairsMemo = [];

    /** @var list<int>|null */
    private ?array $yearIdsMemo = null;

    public function __construct(
        private readonly TeachingMembership $membership,
        private readonly FamilyMembership $family,
        private readonly PersonDirectory $people,
        private readonly PersonEnrollmentDirectory $personEnrollments,
    ) {}

    /** @return list<int> grupos de `groupIdsFor` (tutorías y asignaciones, `RN-ACAD-98`) */
    public function groupIdsOf(User $subject): array
    {
        $userId = (int) $subject->id;

        if (! isset($this->groupIdsMemo[$userId])) {
            $ids = [];

            foreach ($this->yearIds() as $yearId) {
                foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                    $ids[$groupId] = $groupId;
                }
            }

            $this->groupIdsMemo[$userId] = array_values($ids);
        }

        return $this->groupIdsMemo[$userId];
    }

    /** @return list<array{group_id: int, subject_id: int}> pares de `classPairsFor` */
    public function classPairsOf(User $subject): array
    {
        $userId = (int) $subject->id;

        if (! isset($this->classPairsMemo[$userId])) {
            $pairs = [];

            foreach ($this->yearIds() as $yearId) {
                foreach ($this->membership->classPairsFor($userId, $yearId) as $pair) {
                    $pairs["{$pair['group_id']}:{$pair['subject_id']}"] = $pair;
                }
            }

            $this->classPairsMemo[$userId] = array_values($pairs);
        }

        return $this->classPairsMemo[$userId];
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
     * Subconsulta (`SELECT id`) de las evaluaciones de grupo vivas, `cerrada` y publicadas (`RN-CALIF-26`).
     *
     * @return Builder<GroupEvaluation>
     */
    public function publishedEvaluationIds(): Builder
    {
        return GroupEvaluation::query()->where('status', 'cerrada')->whereNotNull('published_at')->select('id');
    }

    /** @return list<int> cursos académicos con alguna evaluación de grupo viva del centro en curso */
    private function yearIds(): array
    {
        return $this->yearIdsMemo ??= array_values(array_map('intval', GroupEvaluation::query()->distinct()->pluck('academic_year_id')->all()));
    }
}
