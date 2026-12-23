<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\InfantCycleAuthorizationService;
use App\Modules\Inf\Http\Requests\ListInfantCycleAuthorizationsRequest;
use App\Modules\Inf\Http\Requests\StoreInfantCycleAuthorizationRequest;
use App\Modules\Inf\Http\Requests\UpdateInfantCycleAuthorizationRequest;
use App\Modules\Inf\Http\Resources\InfantCycleAuthorizationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** REQ-INF/api.md §1.7 (1.18-a2, `REQ-INF-001`). Permisos `ciclo_infantil.leer` y `.actualizar` (solo `todos`). */
class InfantCycleAuthorizationsController extends InfController
{
    public function index(ListInfantCycleAuthorizationsRequest $request, InfantCycleAuthorizationService $service): JsonResponse
    {
        return new JsonResponse(['data' => InfantCycleAuthorizationResource::collection($service->all($request->state()))->resolve()]);
    }

    public function store(StoreInfantCycleAuthorizationRequest $request, InfantCycleAuthorizationService $service): JsonResponse
    {
        $row = $service->create($request->payload());

        return (new InfantCycleAuthorizationResource($row))->response()->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-cycle-authorizations/{$row->public_id}"));
    }

    public function show(string $publicId, InfantCycleAuthorizationService $service): InfantCycleAuthorizationResource
    {
        return new InfantCycleAuthorizationResource($service->find($publicId));
    }

    public function update(UpdateInfantCycleAuthorizationRequest $request, string $publicId, InfantCycleAuthorizationService $service): InfantCycleAuthorizationResource
    {
        // El `404` va antes que cualquier `422` (api.md, reglas comunes).
        $service->find($publicId);

        return new InfantCycleAuthorizationResource($service->update($publicId, $request->payload()));
    }

    public function destroy(string $publicId, InfantCycleAuthorizationService $service): Response
    {
        $service->delete($publicId);

        return response()->noContent();
    }
}
