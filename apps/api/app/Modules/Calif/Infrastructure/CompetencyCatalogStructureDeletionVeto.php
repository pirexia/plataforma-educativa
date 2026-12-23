<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;

/**
 * REQ-CALIF/competencias-1.16-c.md `RN-CALIF-75`, `CA-CALIF-109`: no se borra una etapa con un catálogo de competencias
 * vivo. `acad` lo consulta con la etapa bloqueada `FOR UPDATE`; el alta del catálogo debe bloquearla `FOR SHARE`.
 */
final class CompetencyCatalogStructureDeletionVeto implements StructureDeletionVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function appliesTo(): StructureEntity
    {
        return StructureEntity::EducationLevel;
    }

    public function check(int $internalId): ?VetoFailure
    {
        $count = CompetencyCatalog::query()->where('education_level_id', $internalId)->count();

        return $count > 0 ? new VetoFailure('competency_catalogs', $count) : null;
    }
}
