<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\CompetencyResult;

/**
 * REQ-CALIF/competencias-1.16-c.md `RN-CALIF-71`, `-73`: ¿hay valoraciones vivas de esas competencias? Recuento del centro
 * entero, sin ámbito de actor (como los vetos). Quien escribe retiene el catálogo `FOR UPDATE`, así que ningún `PUT`
 * de valoraciones se cuela entre la comprobación y el borrado.
 */
final class CompetencyResultUsage
{
    /** @param  list<int>  $competencyIds */
    public function existsFor(array $competencyIds): bool
    {
        return $competencyIds !== [] && CompetencyResult::query()->whereIn('competency_id', $competencyIds)->exists();
    }
}
