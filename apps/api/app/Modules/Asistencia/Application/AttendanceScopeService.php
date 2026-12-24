<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Curso\Domain\AcademicYearContext;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-ACAD/asistencia.md §3.3, §7.2 (1.13-a2, `RN-ACAD-180`, `ADR-063 §5.3`): pertenencia docente proyectada sobre los
 * pases de lista. Es el fichero sancionado de `AR-10` que consultan los resolutores `grupo` y `clase` del recurso
 * `asistencia` (los resolutores no consultan el modelo: delegan aquí, como `MatriculaGrupoScopeResolver` en
 * `EnrollmentService`). El servicio único de pases de `1.13-a2` T2 se suma al mapa.
 *
 * Los ámbitos se evalúan con el curso académico **de la fila** (precedente `RN-ALUM-60`): un grupo pertenece a un solo
 * curso, así que «grupo de `groupIdsFor(u, curso del pase)`» es lo mismo que «grupo de la unión de `groupIdsFor(u, Y)` para
 * cada `Y` con pases», que es lo que calcula `groupIdsOf()`. Idéntico razonamiento para los pares (grupo, asignatura) de
 * `classPairsFor`. Sin asignación docente ⇒ nada (deniega).
 *
 * Memoiza por petición (`scoped()` en el `ServiceProvider`): **nunca entre peticiones** (`RN-ACAD-183`,
 * `ADR-044 §4.7`), de modo que una asignación retirada se nota en la petición siguiente. Sin bloqueos.
 */
final class AttendanceScopeService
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
        private readonly AcademicYearContext $yearContext,
    ) {}

    /**
     * `RN-ACAD-182` (1.13-b T2): ids de las matrículas de los alumnos que la persona del sujeto alcanza por un vínculo
     * **activo** (`FamilyMembership`, `REQ-FAM-UNIT-002`; matrículas de cualquier estado y curso, `PersonEnrollmentDirectory`).
     * Sin persona, sin faceta de tutor o sin vínculos activos ⇒ nada. **Sin memoización**: una revocación surte efecto en la
     * petición siguiente, y dentro de esta se consulta una sola vez por uso (`RN-ACAD-183`).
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
     * `RN-ACAD-177`: `todos`, o `grupo` con el grupo en `groupIdsFor(u, curso del grupo)`, o `clase` con el grupo en algún par
     * de `classPairsFor(u, curso del grupo)`. Cualquier otro ámbito (p. ej. `unidad_familiar`) o ninguno ⇒ no. Es la regla de la
     * hoja del día con `group` y del resumen por grupo: no depende de que ya exista algún pase.
     */
    public function reachesGroup(User $actor, PermissionDecision $decision, int $groupId, int $yearId): bool
    {
        if ($decision->isUnrestricted()) {
            return true;
        }

        if ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->membership->groupIdsFor((int) $actor->id, $yearId), true)) {
            return true;
        }

        if ($decision->hasScope(Scope::Clase)) {
            foreach ($this->membership->classPairsFor((int) $actor->id, $yearId) as $pair) {
                if ($pair['group_id'] === $groupId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Grupos que el actor alcanza hoy por `grupo` o `clase` (cursos con pases y curso activo). Sirve para decidir si una
     * matrícula sin pases todavía es suya (`reachesEnrollment` del servicio de pases). `todos` y `unidad_familiar` no pasan por aquí.
     *
     * @return list<int>
     */
    public function reachedGroupIds(User $actor, PermissionDecision $decision): array
    {
        $yearIds = $this->yearIds();
        $active = $this->yearContext->active();

        if ($active !== null && ! in_array($active->id, $yearIds, true)) {
            $yearIds[] = $active->id;
        }

        $ids = [];

        foreach ($yearIds as $yearId) {
            if ($decision->hasScope(Scope::Grupo)) {
                foreach ($this->membership->groupIdsFor((int) $actor->id, $yearId) as $groupId) {
                    $ids[$groupId] = $groupId;
                }
            }

            if ($decision->hasScope(Scope::Clase)) {
                foreach ($this->membership->classPairsFor((int) $actor->id, $yearId) as $pair) {
                    $ids[$pair['group_id']] = $pair['group_id'];
                }
            }
        }

        return array_values($ids);
    }

    /**
     * `grupo(u)` sobre los cursos con pases.
     *
     * @return list<int>
     */
    public function groupIdsOf(User $subject): array
    {
        return $this->groupIdsMemo[$this->tenant->tenantId().':'.(int) $subject->id] ??= $this->computeGroupIds((int) $subject->id);
    }

    /**
     * `clase(u)` sobre los cursos con pases: pares (grupo, asignatura).
     *
     * @return list<array{group_id: int, subject_id: int}>
     */
    public function classPairsOf(User $subject): array
    {
        return $this->classPairsMemo[$this->tenant->tenantId().':'.(int) $subject->id] ??= $this->computeClassPairs((int) $subject->id);
    }

    /**
     * Subconsulta (`SELECT id`) de los pases de esos grupos: la usa el resolutor `grupo` sobre las marcas, que heredan el
     * alcance de su pase (`RN-ACAD-180`).
     *
     * @param  list<int>  $groupIds
     * @return Builder<AttendanceRoll>
     */
    public function rollIdsInGroups(array $groupIds): Builder
    {
        return AttendanceRoll::query()->whereIn('group_id', $groupIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de los pases **de sesión** cuyo par (grupo, asignatura) está en `$pairs`. Un pase diario
     * no tiene asignatura y no se alcanza por `clase` (`RN-ACAD-180`).
     *
     * @param  list<array{group_id: int, subject_id: int}>  $pairs
     * @return Builder<AttendanceRoll>
     */
    public function rollIdsInClasses(array $pairs): Builder
    {
        return $this->constrainToClasses(AttendanceRoll::query(), $pairs)->select('id');
    }

    /**
     * Restringe una consulta de pases a los pares (grupo, asignatura) dados.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<array{group_id: int, subject_id: int}>  $pairs
     * @return Builder<TModel>
     */
    public function constrainToClasses(Builder $query, array $pairs): Builder
    {
        return $query->whereNotNull('subject_id')->where(function (Builder $outer) use ($pairs): void {
            foreach ($pairs as $pair) {
                $outer->orWhere(fn (Builder $inner) => $inner->where('group_id', $pair['group_id'])->where('subject_id', $pair['subject_id']));
            }
        });
    }

    /** @return list<int> */
    private function computeGroupIds(int $userId): array
    {
        $ids = [];

        foreach ($this->yearIds() as $yearId) {
            foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                $ids[$groupId] = $groupId;
            }
        }

        return array_values($ids);
    }

    /** @return list<array{group_id: int, subject_id: int}> */
    private function computeClassPairs(int $userId): array
    {
        $pairs = [];

        foreach ($this->yearIds() as $yearId) {
            foreach ($this->membership->classPairsFor($userId, $yearId) as $pair) {
                $pairs["{$pair['group_id']}:{$pair['subject_id']}"] = $pair;
            }
        }

        return array_values($pairs);
    }

    /**
     * @return list<int> cursos académicos con algún pase o alerta vivos del centro en curso (una alerta sobrevive a la anulación de
     *                   los pases que la causaron: no se borra, `RN-ACAD-190`, y se alcanza por el grupo que guarda, `RN-ACAD-192`)
     */
    public function yearIds(): array
    {
        return $this->yearIdsMemo[$this->tenant->tenantId()] ??= array_values(array_unique(array_map('intval', array_merge(
            AttendanceRoll::query()->distinct()->pluck('academic_year_id')->all(),
            AttendanceAlert::query()->distinct()->pluck('academic_year_id')->all(),
        ))));
    }
}
