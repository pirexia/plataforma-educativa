<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Tenancy\TenantContext;

/**
 * REQ-INF/permisos.md §3.1 (1.18-b, `ADR-044 §3.4`, `ADR-063 §5.2`): a quién alcanzan los resolutores de `agenda_infantil`.
 * Sin asignación o sin vínculo ⇒ nada. Memoiza por petición (`scoped()`), **nunca entre peticiones**; la familia no memoiza.
 */
final class DailyLogScopeService
{
    /** @var array<string, list<int>> */
    private array $groupIdsMemo = [];

    public function __construct(
        private readonly TeachingMembership $membership,
        private readonly FamilyMembership $family,
        private readonly TenantContext $tenant,
        private readonly PersonDirectory $people,
        private readonly DailyLogReader $logs,
    ) {}

    /** @return list<int> `groupIdsFor(u, curso)` unido sobre los cursos con partes */
    public function groupIdsOf(User $subject): array
    {
        return $this->groupIdsMemo[$this->tenant->tenantId().':'.(int) $subject->id] ??= $this->computeGroupIds((int) $subject->id);
    }

    /**
     * Personas de los alumnos con vínculo **activo** que no restringe la categoría `salud` (`OPEN-INF-04`).
     *
     * @return list<int>
     */
    public function familyStudentPersonIdsOf(User $subject): array
    {
        $personId = $this->people->personIdForUser((int) $subject->id);

        return $personId === null ? [] : $this->family->studentPersonIdsReachedBy($personId, 'salud');
    }

    /** @return list<int> */
    private function computeGroupIds(int $userId): array
    {
        $ids = [];

        foreach ($this->logs->academicYearIds() as $yearId) {
            foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                $ids[$groupId] = $groupId;
            }
        }

        return array_values($ids);
    }
}
