<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\DevelopmentIndicatorService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Http\Requests\ListDevelopmentIndicatorsRequest;
use App\Modules\Inf\Http\Requests\StoreDevelopmentIndicatorRequest;
use App\Modules\Inf\Http\Requests\UpdateDevelopmentIndicatorRequest;
use App\Modules\Inf\Http\Resources\DevelopmentIndicatorResource;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §3.1 (1.18-c, `REQ-INF-002`): indicadores de desarrollo. Permisos `informe_desarrollo.*`. */
class InfantDevelopmentIndicatorsController extends InfController
{
    public function __construct(private readonly DevelopmentIndicatorService $service) {}

    public function index(ListDevelopmentIndicatorsRequest $request, InfYears $years): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $rows = $this->service->list($year, $request->ageBandFilter(), $request->areaFilter());

        return new JsonResponse(['data' => DevelopmentIndicatorResource::collection($rows)->resolve()]);
    }

    public function store(StoreDevelopmentIndicatorRequest $request): JsonResponse
    {
        $row = $this->service->create($request->payload(), $this->actor($request), $this->decision($request));

        return (new DevelopmentIndicatorResource($row))->response()->setStatusCode(201);
    }

    public function update(UpdateDevelopmentIndicatorRequest $request, string $publicId): DevelopmentIndicatorResource
    {
        $actor = $this->actor($request);
        // El recurso de la ruta se resuelve antes de validar el cuerpo: inexistente es `404`, no `422`.
        $this->service->find($publicId, $actor);

        return new DevelopmentIndicatorResource($this->service->update($publicId, $request->payload(), $actor, $this->decision($request)));
    }

    public function destroy(Request $request, string $publicId): Response
    {
        $this->service->delete($publicId, $this->actor($request), $this->decision($request));

        return response()->noContent();
    }

    private function decision(Request $request): PermissionDecision
    {
        $decision = $request->attributes->get('permission_decision');

        // Obligatoria: la deja `RequirePermission`; sin ella no se sabe si el ámbito es `todos`.
        if (! $decision instanceof PermissionDecision) {
            throw new \LogicException('Falta la decisión de permiso de informe_desarrollo.');
        }

        return $decision;
    }
}
