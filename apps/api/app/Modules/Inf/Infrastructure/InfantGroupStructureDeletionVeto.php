<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Inf\Domain\Models\InfantGroup;

/**
 * REQ-INF/funcional.md §6, api.md §1.8, `CA-INF-015` (1.18-a1): un grupo con tramo no se borra. Sin ámbito de actor y sin
 * bloquear filas.
 */
final class InfantGroupStructureDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::Group;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = InfantGroup::query()->where('group_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('infant_groups', $count) : null;
    }
}
