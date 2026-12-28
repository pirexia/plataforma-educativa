<?php

namespace App\Modules\Inf\Http\Requests;

/** REQ-INF/api.md §3.2: `PATCH` del informe; lo valida el servicio tras el `404` y el estado (`raw()`). */
class UpdateDevelopmentReportRequest extends InfWriteRequest
{
    /** @return array<string, mixed> */
    public function raw(): array
    {
        return $this->body();
    }
}
