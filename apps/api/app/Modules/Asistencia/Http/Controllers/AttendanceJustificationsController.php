<?php

namespace App\Modules\Asistencia\Http\Controllers;

use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Application\AttendanceRollWriteRateLimit;
use App\Modules\Asistencia\Http\Requests\JustifyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoints 9 y 10 (1.13-b T2, `RN-ACAD-184`, `-185`): justificar un intervalo y retirar la
 * justificación de una marca. Acción del centro (`asistencia.aprobar`). El límite de tasa cuenta todos los intentos y va antes de
 * resolver nada del cuerpo (la matrícula llega por `public_id`).
 */
class AttendanceJustificationsController extends AsistenciaController
{
    public function store(JustifyRequest $request, AttendanceRollService $service, AttendanceRollWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id, 'justification');

        $justified = $service->justify($actor, $this->decision($request), $request->payload());

        return response()->json(['justified' => $justified]);
    }

    public function destroy(Request $request, string $publicId, AttendanceRollService $service, AttendanceRollWriteRateLimit $rateLimit): Response
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id, 'justification');

        $service->retractJustification($actor, $this->decision($request), $publicId);

        return response()->noContent();
    }
}
