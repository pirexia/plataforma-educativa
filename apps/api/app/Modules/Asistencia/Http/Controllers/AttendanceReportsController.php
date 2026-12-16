<?php

namespace App\Modules\Asistencia\Http\Controllers;

use App\Modules\Asistencia\Application\AttendanceReportService;
use App\Modules\Asistencia\Http\Requests\IndexMarksRequest;
use App\Modules\Asistencia\Http\Requests\SummaryRequest;
use App\Modules\Asistencia\Http\Resources\AttendanceViewResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoints 7 y 8 (1.13-b T2): marcas de una matrícula y resumen de un grupo en un intervalo. Todo
 * acotado por ámbito en el servicio; lo no alcanzado es `404` idéntico a lo inexistente (`RN-ACAD-183`).
 */
class AttendanceReportsController extends AsistenciaController
{
    public function marks(IndexMarksRequest $request, AttendanceReportService $reports): JsonResponse
    {
        $decision = $this->decision($request);
        $page = $reports->marksOfEnrollment(
            $decision,
            $this->actor($request),
            $request->filters(),
            max(1, $request->integer('page', 1)),
            $request->integer('per_page', 25),
        );

        $page->setCollection(collect($reports->presentMarks(array_values($page->items()), $decision)));

        return PagePaginatedResponse::make($page, AttendanceViewResource::class);
    }

    public function summary(SummaryRequest $request, AttendanceReportService $reports): AttendanceViewResource
    {
        return new AttendanceViewResource($reports->summary($this->decision($request), $this->actor($request), $request->filters()));
    }
}
