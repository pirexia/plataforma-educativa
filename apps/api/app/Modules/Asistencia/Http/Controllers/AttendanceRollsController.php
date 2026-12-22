<?php

namespace App\Modules\Asistencia\Http\Controllers;

use App\Modules\Asistencia\Application\AttendanceReadAudit;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Application\AttendanceRollWriteRateLimit;
use App\Modules\Asistencia\Application\DaySheetService;
use App\Modules\Asistencia\Http\Requests\DaySheetRequest;
use App\Modules\Asistencia\Http\Requests\IndexRollsRequest;
use App\Modules\Asistencia\Http\Requests\StoreRollRequest;
use App\Modules\Asistencia\Http\Requests\UpdateRollRequest;
use App\Modules\Asistencia\Http\Resources\AttendanceRollResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-ACAD/asistencia.md §6.1 (1.13-a2 T2, endpoints 1 a 6). Permisos del recurso `asistencia`. Todo acotado por ámbito con
 * `ScopedQuery` en el servicio: lo no alcanzado es `404` (`RN-ACAD-183`). El alta exige `Idempotency-Key` (`RN-ACAD-169`).
 */
class AttendanceRollsController extends AsistenciaController
{
    public function daySheet(DaySheetRequest $request, DaySheetService $sheet): JsonResponse
    {
        return response()->json($sheet->build($this->actor($request), $this->decision($request), $request->dateParam(), $request->groupParam()));
    }

    public function index(IndexRollsRequest $request, AttendanceRollService $service, AttendanceReadAudit $readAudit): JsonResponse
    {
        $page = $service->page(
            $this->decision($request),
            $this->actor($request),
            $request->filters(),
            max(1, $request->integer('page', 1)),
            $request->integer('per_page', 25),
        );

        $rolls = array_values($page->items());
        $views = $service->present($rolls, false);
        $readAudit->rolls($rolls, $views, AttendanceReadAudit::PURPOSE_ROLL_LIST);
        $page->setCollection(collect($views));

        return PagePaginatedResponse::make($page, AttendanceRollResource::class);
    }

    public function show(Request $request, string $publicId, AttendanceRollService $service, AttendanceReadAudit $readAudit): AttendanceRollResource
    {
        $roll = $service->findScoped($publicId, $this->decision($request), $this->actor($request));
        $view = $service->present([$roll], true)[0];
        $readAudit->roll($roll, count($view['marks']));

        return new AttendanceRollResource($view);
    }

    public function store(StoreRollRequest $request, AttendanceRollService $service, AttendanceRollWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        // C5: el límite cuenta todos los intentos y va antes de resolver nada del cuerpo.
        $rateLimit->hit((int) $actor->id);

        $roll = $service->create($actor, $this->decision($request), $request->payload());

        return (new AttendanceRollResource($service->present([$roll], true)[0]))
            ->response()
            ->setStatusCode(201)
            ->header('Location', url("/api/v1/attendance-rolls/{$roll->public_id}"));
    }

    public function update(UpdateRollRequest $request, string $publicId, AttendanceRollService $service): AttendanceRollResource
    {
        $roll = $service->update($this->actor($request), $this->decision($request), $publicId, $request->payload());

        return new AttendanceRollResource($service->present([$roll], true)[0]);
    }

    public function destroy(Request $request, string $publicId, AttendanceRollService $service): Response
    {
        $service->annul($this->actor($request), $this->decision($request), $publicId);

        return response()->noContent();
    }
}
