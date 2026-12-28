<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Support\Tenancy\TenantContext;

/**
 * REQ-INF/permisos.md §3.1 (1.18-d, `ADR-044 §3.4`, `ADR-063 §5.2`): grupos que alcanza el resolutor `grupo` de
 * `adaptacion_infantil`. La familia usa la regla del parte (`DailyLogScopeService::familyStudentPersonIdsOf`, con `salud`).
 * Memoiza por petición (`scoped()`), **nunca entre peticiones**.
 */
final class AdaptationScopeService
{
    /** @var array<string, list<int>> */
    private array $groupIdsMemo = [];

    public function __construct(
        private readonly TeachingMembership $membership,
        private readonly TenantContext $tenant,
        private readonly AdaptationPlanReader $plans,
    ) {}

    /** @return list<int> `groupIdsFor(u, curso)` unido sobre los cursos con planes */
    public function groupIdsOf(User $subject): array
    {
        return $this->groupIdsMemo[$this->tenant->tenantId().':'.(int) $subject->id] ??= $this->computeGroupIds((int) $subject->id);
    }

    /** @return list<int> */
    private function computeGroupIds(int $userId): array
    {
        $ids = [];

        foreach ($this->plans->academicYearIds() as $yearId) {
            foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                $ids[$groupId] = $groupId;
            }
        }

        return array_values($ids);
    }
}
