<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Inf\Application\DailyLogReader;

/**
 * REQ-INF/funcional.md §13.3.2 punto 10 (1.18-b, `CA-INF-039`): un grupo con partes vivos no se borra, tenga o no tramo
 * todavía. Sin ámbito de actor y sin bloquear filas.
 */
final class InfantDailyLogStructureDeletionVeto implements StructureDeletionVeto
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
        $count = app(DailyLogReader::class)->liveCountOfGroup($internalId);

        return $count > 0 ? new VetoFailure('infant_daily_logs', $count) : null;
    }
}
