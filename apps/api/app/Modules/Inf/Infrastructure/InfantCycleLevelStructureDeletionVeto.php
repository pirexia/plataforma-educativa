<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;

/**
 * REQ-INF/funcional.md §6, §7.5, `CA-INF-015` (1.18-a1): una etapa marcada como primer ciclo no se borra. Sin ámbito de
 * actor y sin bloquear filas.
 */
final class InfantCycleLevelStructureDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::EducationLevel;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = InfantCycleLevel::query()->where('education_level_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('infant_cycle_levels', $count) : null;
    }
}
