<?php

namespace App\Modules\Asistencia\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoints 7 a 14 (1.13-b T2): un `array` ya presentado por el servicio (marca, alerta, resumen,
 * ajustes), sin identificadores internos (`RN-ACAD-162`). El recurso solo lo envuelve.
 */
class AttendanceViewResource extends JsonResource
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
