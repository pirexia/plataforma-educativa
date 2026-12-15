<?php

namespace App\Modules\Asistencia\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-ACAD/asistencia.md §6.2: un pase ya presentado por `AttendanceRollService::present()` (una consulta por tipo para el
 * lote, sin ids internos, `RN-ACAD-162`). El recurso envuelve el `array` presentado.
 */
class AttendanceRollResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $view */
        $view = $this->resource;

        return $view;
    }
}
