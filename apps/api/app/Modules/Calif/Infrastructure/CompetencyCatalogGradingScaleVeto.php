<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;

/**
 * REQ-CALIF/competencias-1.16-c.md `RN-CALIF-75`, `CA-CALIF-109`: una escala asignada a un catálogo vivo está en uso; no
 * se borra ni se altera en lo que `acad` consulta (`RN-ACAD-77`).
 */
final class CompetencyCatalogGradingScaleVeto implements GradingScaleVeto
{
    public function moduleCode(): string
    {
        return 'calif';
    }

    public function check(GradingScaleVetoContext $context): ?VetoFailure
    {
        $count = CompetencyCatalog::query()->where('grading_scale_id', $context->scaleId)->count();

        return $count > 0 ? new VetoFailure('competency_catalogs', $count) : null;
    }
}
