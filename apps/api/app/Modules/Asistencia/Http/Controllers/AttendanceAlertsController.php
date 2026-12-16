<?php

namespace App\Modules\Asistencia\Http\Controllers;

use App\Modules\Asistencia\Application\AttendanceAlertService;
use App\Modules\Asistencia\Http\Requests\AttendAlertRequest;
use App\Modules\Asistencia\Http\Requests\IndexAlertsRequest;
use App\Modules\Asistencia\Http\Resources\AttendanceViewResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoints 13 y 14 (1.13-b T2, `RN-ACAD-190` a `-193`): bandeja de alertas de faltas sin justificar y
 * su atención. Solo las ve quien alcanza la matrícula con `todos` o `grupo`; lo demás, `404` o lista vacía (`RN-ACAD-183`).
 */
class AttendanceAlertsController extends AsistenciaController
{
    public function index(IndexAlertsRequest $request, AttendanceAlertService $alerts): JsonResponse
    {
        $page = $alerts->page(
            $this->decision($request),
            $this->actor($request),
            $request->filters(),
            max(1, $request->integer('page', 1)),
            $request->integer('per_page', 25),
        );

        $page->setCollection(collect($alerts->present(array_values($page->items()))));

        return PagePaginatedResponse::make($page, AttendanceViewResource::class);
    }

    public function update(AttendAlertRequest $request, string $publicId, AttendanceAlertService $alerts): AttendanceViewResource
    {
        $request->validateBody();
        $alert = $alerts->attend($this->actor($request), $this->decision($request), $publicId);

        return new AttendanceViewResource($alerts->present([$alert])[0]);
    }
}
