<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\InfantRatioExceptionService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Http\Requests\CancelInfantRatioExceptionRequest;
use App\Modules\Inf\Http\Requests\ListInfantRatioExceptionsRequest;
use App\Modules\Inf\Http\Requests\StoreInfantRatioExceptionRequest;
use App\Modules\Inf\Http\Resources\InfantRatioExceptionResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REQ-INF/api.md §1.5 (1.18-a2, `REQ-INF-001`). Permisos `ciclo_infantil.leer` y `.aprobar` (solo `todos`). */
class InfantRatioExceptionsController extends InfController
{
    public function index(ListInfantRatioExceptionsRequest $request, InfantRatioExceptionService $service, InfYears $years): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $page = $service->page($year, $request->group(), $request->state(), max(1, $request->integer('page', 1)), $request->integer('per_page', 25));
        $service->attachViews(array_values($page->items()));

        return PagePaginatedResponse::make($page, InfantRatioExceptionResource::class);
    }

    public function store(StoreInfantRatioExceptionRequest $request, InfantRatioExceptionService $service): JsonResponse
    {
        $grant = $service->grant($request->payload(), $this->actor($request));
        $service->attachViews([$grant]);

        return (new InfantRatioExceptionResource($grant))->response()->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-ratio-exceptions/{$grant->public_id}"));
    }

    public function show(Request $request, string $publicId, InfantRatioExceptionService $service): InfantRatioExceptionResource
    {
        $grant = $service->find($publicId, $this->actor($request));
        $service->attachViews([$grant]);

        return new InfantRatioExceptionResource($grant);
    }

    public function cancel(CancelInfantRatioExceptionRequest $request, string $publicId, InfantRatioExceptionService $service): InfantRatioExceptionResource
    {
        // El `404` va antes que cualquier `422` (api.md, reglas comunes).
        $service->find($publicId, $this->actor($request));
        $grant = $service->cancel($publicId, $request->reason(), $this->actor($request));
        $service->attachViews([$grant]);

        return new InfantRatioExceptionResource($grant);
    }
}
