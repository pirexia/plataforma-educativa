<?php

namespace App\Modules\Inf\Http\Requests;

/** REQ-INF/api.md §4: `PATCH` del plan y de un día; los valida el servicio tras el `404` (`raw()`). */
class UpdateAdaptationPlanRequest extends InfWriteRequest
{
    /** @return array<string, mixed> */
    public function raw(): array
    {
        return $this->body();
    }
}
