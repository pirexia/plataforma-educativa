<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\ReportCardSettingsService;
use App\Modules\Calif\Http\Requests\UpdateReportCardSettingsRequest;
use App\Modules\Calif\Http\Resources\ReportCardSettingsResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REQ-CALIF/api.md §4, ajustes del boletín (1.17-a). Permisos del recurso `configuracion_evaluacion` (solo `todos`). */
class ReportCardSettingsController extends CalifController
{
    public function show(Request $request, ReportCardSettingsService $service): JsonResponse
    {
        return $this->respond($request, new ReportCardSettingsResource($service->find()));
    }

    public function update(UpdateReportCardSettingsRequest $request, ReportCardSettingsService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $rateLimit->hit((int) $this->actor($request)->id);

        return $this->respond($request, new ReportCardSettingsResource($service->update($request->payload())));
    }

    /** Siempre `200`: un recurso recién creado respondería `201` y uno sin fila, con cuerpo vacío. */
    private function respond(Request $request, ReportCardSettingsResource $resource): JsonResponse
    {
        return response()->json($resource->toArray($request));
    }
}
