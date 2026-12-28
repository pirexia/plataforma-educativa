<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Inf\Application\DevelopmentReportReader;

/**
 * REQ-INF/funcional.md §13.4.2 punto 10 (1.18-c): un grupo con informes vivos no se borra. Sin ámbito de actor.
 */
final class InfantReportStructureDeletionVeto implements StructureDeletionVeto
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
        $count = app(DevelopmentReportReader::class)->liveCountOfGroup($internalId);

        return $count > 0 ? new VetoFailure('infant_development_reports', $count) : null;
    }
}
