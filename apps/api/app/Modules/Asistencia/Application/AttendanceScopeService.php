<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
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
    /** @var array<int, list<int>> */
    private array $groupIdsMemo = [];

    /** @var array<int, list<array{group_id: int, subject_id: int}>> */
    private array $classPairsMemo = [];

    /** @var list<int>|null */
    private ?array $yearIdsMemo = null;

    public function __construct(private readonly TeachingMembership $membership) {}

    /**
     * `grupo(u)` sobre los cursos con pases.
     *
     * @return list<int>
     */
    public function groupIdsOf(User $subject): array
    {
        return $this->groupIdsMemo[(int) $subject->id] ??= $this->computeGroupIds((int) $subject->id);
    }

    /**
     * `clase(u)` sobre los cursos con pases: pares (grupo, asignatura).
     *
     * @return list<array{group_id: int, subject_id: int}>
     */
    public function classPairsOf(User $subject): array
    {
        return $this->classPairsMemo[(int) $subject->id] ??= $this->computeClassPairs((int) $subject->id);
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

    /** @return list<int> cursos académicos con algún pase vivo del centro en curso */
    private function yearIds(): array
    {
        return $this->yearIdsMemo ??= array_map('intval', AttendanceRoll::query()->distinct()->pluck('academic_year_id')->all());
    }
}
