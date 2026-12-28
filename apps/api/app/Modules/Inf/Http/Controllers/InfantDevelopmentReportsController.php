<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\DevelopmentReportService;
use App\Modules\Inf\Http\Requests\ListDevelopmentReportsRequest;
use App\Modules\Inf\Http\Requests\ReturnDevelopmentReportRequest;
use App\Modules\Inf\Http\Requests\StoreDevelopmentReportRequest;
use App\Modules\Inf\Http\Requests\UpdateDevelopmentReportRequest;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §3.2 (1.18-c, `REQ-INF-002`): informes de desarrollo. Permisos `informe_desarrollo.*`. */
class InfantDevelopmentReportsController extends InfController
{
    public function __construct(private readonly DevelopmentReportService $service) {}

    public function index(ListDevelopmentReportsRequest $request): JsonResponse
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

    public function store(StoreDevelopmentReportRequest $request): JsonResponse
    {
        $report = $this->service->create($request->payload(), $this->actor($request), $this->decision($request));

        return response()->json($report, 201, ['Location' => url("/api/v1/infant-development-reports/{$report['public_id']}")]);
    }

    public function update(UpdateDevelopmentReportRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->update($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function destroy(Request $request, string $publicId): Response
    {
        $this->service->delete($publicId, $this->actor($request), $this->decision($request));

        return response()->noContent();
    }

    public function submit(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->submit($publicId, $this->actor($request), $this->decision($request)));
    }

    public function validation(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->validate($publicId, $this->actor($request), $this->decision($request)));
    }

    public function publish(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->publish($publicId, $this->actor($request), $this->decision($request)));
    }

    public function giveBack(ReturnDevelopmentReportRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->return($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function rectify(Request $request, string $publicId): JsonResponse
    {
        $report = $this->service->rectify($publicId, $this->actor($request), $this->decision($request));

        return response()->json($report, 201, ['Location' => url("/api/v1/infant-development-reports/{$report['public_id']}")]);
    }

    private function decision(Request $request): PermissionDecision
    {
        $decision = $request->attributes->get('permission_decision');

        // Obligatoria: la deja `RequirePermission`; sin ella no se acota por ámbito.
        if (! $decision instanceof PermissionDecision) {
            throw new \LogicException('Falta la decisión de permiso de informe_desarrollo.');
        }

        return $decision;
    }
}
