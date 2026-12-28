<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Tenancy\TenantContext;

/**
 * REQ-INF/permisos.md §3.1 (1.18-c, `ADR-044 §3.4`, `ADR-063 §5.2`): a quién alcanzan los resolutores de
 * `informe_desarrollo`. La familia, **sin** categoría: el informe no es un dato de salud. Memoiza por petición (`scoped()`),
 * **nunca entre peticiones**; la familia no memoiza.
 */
final class DevelopmentReportScopeService
{
    /** @var array<string, list<int>> */
    private array $groupIdsMemo = [];

    public function __construct(
        private readonly TeachingMembership $membership,
        private readonly FamilyMembership $family,
        private readonly TenantContext $tenant,
        private readonly PersonDirectory $people,
        private readonly DevelopmentReportReader $reports,
    ) {}

    /** @return list<int> `groupIdsFor(u, curso)` unido sobre los cursos con informes */
    public function groupIdsOf(User $subject): array
    {
        return $this->groupIdsMemo[$this->tenant->tenantId().':'.(int) $subject->id] ??= $this->computeGroupIds((int) $subject->id);
    }

    /** @return list<int> personas de los alumnos con vínculo **activo** */
    public function familyStudentPersonIdsOf(User $subject): array
    {
        $personId = $this->people->personIdForUser((int) $subject->id);

        return $personId === null ? [] : $this->family->studentPersonIdsReachedBy($personId);
    }

    /** @return list<int> */
    private function computeGroupIds(int $userId): array
    {
        $ids = [];

        foreach ($this->reports->academicYearIds() as $yearId) {
            foreach ($this->membership->groupIdsFor($userId, $yearId) as $groupId) {
                $ids[$groupId] = $groupId;
            }
        }

        return array_values($ids);
    }
}
