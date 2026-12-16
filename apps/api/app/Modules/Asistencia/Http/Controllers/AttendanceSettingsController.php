<?php

namespace App\Modules\Asistencia\Http\Controllers;

use App\Modules\Asistencia\Application\AttendanceSettingsService;
use App\Modules\Asistencia\Http\Requests\PutSettingsRequest;
use App\Modules\Asistencia\Http\Resources\AttendanceViewResource;
use Illuminate\Http\Request;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoints 11 y 12 (1.13-b T2): ajustes del centro (umbral de alertas). Solo ámbito `todos`
 * (`configuracion_asistencia.*`).
 */
class AttendanceSettingsController extends AsistenciaController
{
    public function show(Request $request, AttendanceSettingsService $settings): AttendanceViewResource
    {
        return new AttendanceViewResource($settings->present($settings->current()));
    }

    public function update(PutSettingsRequest $request, AttendanceSettingsService $settings): AttendanceViewResource
    {
        return new AttendanceViewResource($settings->present($settings->put($request->threshold())));
    }
}
