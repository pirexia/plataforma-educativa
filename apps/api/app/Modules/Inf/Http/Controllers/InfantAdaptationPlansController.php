<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\AdaptationPlanService;
use App\Modules\Inf\Http\Requests\ListAdaptationPlansRequest;
use App\Modules\Inf\Http\Requests\StoreAdaptationPlanRequest;
use App\Modules\Inf\Http\Requests\UpdateAdaptationPlanRequest;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §4 (1.18-d, `REQ-INF-004`): plan de adaptación (personal y lecturas de familia). Permisos `adaptacion_infantil.*`. */
class InfantAdaptationPlansController extends InfController
{
    public function __construct(private readonly AdaptationPlanService $service) {}

    public function index(ListAdaptationPlansRequest $request): JsonResponse
    {
        $page = max(1, $request->integer('page', 1));
        $perPage = $request->integer('per_page', 25);
        $result = $this->service->page($request->academicYear(), $request->filters(), $page, $perPage, $this->actor($request), $this->decision($request));

        return response()->json(['data' => $result['rows'], 'meta' => [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => $result['total'],
            'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
        ]]);
    }

    public function show(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->show($publicId, $this->actor($request), $this->decision($request)));
    }

    public function store(StoreAdaptationPlanRequest $request): JsonResponse
    {
        $plan = $this->service->create($request->payload(), $this->actor($request), $this->decision($request));

        return response()->json($plan, 201, ['Location' => url("/api/v1/infant-adaptation-plans/{$plan['public_id']}")]);
    }

    public function update(UpdateAdaptationPlanRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->update($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function updateDay(UpdateAdaptationPlanRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->recordEvolution($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function publish(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->publish($publicId, $this->actor($request), $this->decision($request)));
    }

    public function destroy(Request $request, string $publicId): Response
    {
        $this->service->delete($publicId, $this->actor($request), $this->decision($request));

        return response()->noContent();
    }

    private function decision(Request $request): PermissionDecision
    {
        $decision = $request->attributes->get('permission_decision');

        // Obligatoria: la deja `RequirePermission`; sin ella no se acota por ámbito.
        if (! $decision instanceof PermissionDecision) {
            throw new \LogicException('Falta la decisión de permiso de adaptacion_infantil.');
        }

        return $decision;
    }
}
