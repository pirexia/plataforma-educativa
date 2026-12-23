<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\Models\GroupTutor;
use App\Modules\Acad\Domain\Models\TeachingAssignment;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Support\Tenancy\TenantContext;

/**
 * `RN-ACAD-98`, §18.7: una sola consulta (`UNION` de tutorías y asignaciones),
 * ambas por `TenantScope` y borrado lógico. Memoizada por petición, centro,
 * usuario y curso (registrada con `scoped()`).
 */
final class EloquentTeachingMembership implements TeachingMembership
{
    /** @var array<string, list<int>> */
    private array $memo = [];

    /** @var array<string, list<int>> */
    private array $tutoredMemo = [];

    /** @var array<string, list<array{group_id: int, subject_id: int}>> */
    private array $pairsMemo = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function groupIdsFor(int $userId, int $academicYearId): array
    {
        $key = $this->tenantContext->tenantId().':'.$userId.':'.$academicYearId;

        if (! isset($this->memo[$key])) {
            $assignments = TeachingAssignment::query()
                ->where('user_id', $userId)->where('academic_year_id', $academicYearId)
                ->select('group_id');

            $ids = GroupTutor::query()
                ->where('user_id', $userId)->where('academic_year_id', $academicYearId)
                ->select('group_id')
                ->union($assignments)
                ->orderBy('group_id')
                ->pluck('group_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $this->memo[$key] = $ids;
        }

        return $this->memo[$key];
    }

    public function tutoredGroupIdsFor(int $userId, int $academicYearId): array
    {
        $key = $this->tenantContext->tenantId().':'.$userId.':'.$academicYearId;

        return $this->tutoredMemo[$key] ??= GroupTutor::query()
            ->where('user_id', $userId)->where('academic_year_id', $academicYearId)
            ->distinct()
            ->orderBy('group_id')
            ->pluck('group_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function classPairsFor(int $userId, int $academicYearId): array
    {
        $key = $this->tenantContext->tenantId().':'.$userId.':'.$academicYearId;

        if (! isset($this->pairsMemo[$key])) {
            // `TenantScope` y borrado lógico de la asignación; la asignatura sale de `group_subjects` (mismo centro por
            // la FK compuesta; se acota igualmente por `tenant_id` y por fila viva).
            $this->pairsMemo[$key] = TeachingAssignment::query()
                ->join('group_subjects as gs', 'gs.id', '=', 'teaching_assignments.group_subject_id')
                ->whereColumn('gs.tenant_id', 'teaching_assignments.tenant_id')
                ->whereNull('gs.deleted_at')
                ->where('teaching_assignments.user_id', $userId)
                ->where('teaching_assignments.academic_year_id', $academicYearId)
                ->select('teaching_assignments.group_id', 'gs.subject_id')
                ->distinct()
                ->orderBy('teaching_assignments.group_id')
                ->orderBy('gs.subject_id')
                ->get()
                ->map(static fn ($row): array => ['group_id' => (int) $row->getAttribute('group_id'), 'subject_id' => (int) $row->getAttribute('subject_id')])
                ->all();
        }

        return $this->pairsMemo[$key];
    }
}
