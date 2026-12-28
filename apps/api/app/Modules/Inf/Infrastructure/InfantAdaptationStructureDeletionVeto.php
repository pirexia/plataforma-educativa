<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Inf\Application\AdaptationPlanReader;

/**
 * REQ-INF/funcional.md §13.5.2 punto 9 (1.18-d, `CA-INF-134`): un grupo con planes vivos no se borra, tenga o no tramo
 * todavía. Sin ámbito de actor y sin bloquear filas.
 */
final class InfantAdaptationStructureDeletionVeto implements StructureDeletionVeto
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
        $count = app(AdaptationPlanReader::class)->liveCountOfGroup($internalId);

        return $count > 0 ? new VetoFailure('infant_adaptation_plans', $count) : null;
    }
}
