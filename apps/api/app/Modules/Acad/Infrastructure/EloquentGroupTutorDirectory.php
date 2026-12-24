<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\GroupTutorDirectory;
use App\Modules\Acad\Domain\Models\GroupTutor;

/** `OPEN-CALIF-32`: por `TenantScope` y borrado lógico. */
final class EloquentGroupTutorDirectory implements GroupTutorDirectory
{
    public function tutorUserIdsOf(int $groupId): array
    {
        return array_values(GroupTutor::query()
            ->where('group_id', $groupId)
            ->orderBy('id')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all());
    }
}
