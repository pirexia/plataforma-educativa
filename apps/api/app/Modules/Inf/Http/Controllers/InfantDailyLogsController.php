<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\DailyLogService;
use App\Modules\Inf\Http\Requests\BulkDailyLogEntriesRequest;
use App\Modules\Inf\Http\Requests\DailyLogDayRequest;
use App\Modules\Inf\Http\Requests\DailyLogGroupPublicationRequest;
use App\Modules\Inf\Http\Requests\DailyLogHistoryRequest;
use App\Modules\Inf\Http\Requests\StoreDailyLogEntryRequest;
use App\Modules\Inf\Http\Requests\StoreDailyLogRequest;
use App\Modules\Inf\Http\Requests\UpdateDailyLogRequest;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §2 (1.18-b, `REQ-INF-003`): parte diario (personal y lecturas de familia). Permisos `agenda_infantil.*` con ámbito. */
class InfantDailyLogsController extends InfController
{
    public function __construct(private readonly DailyLogService $service) {}

    public function day(DailyLogDayRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->service->day(
            (string) $request->validated('group'),
            (string) $request->validated('date'),
            $this->actor($request),
            $this->decision($request),
        )]);
    }

    public function index(DailyLogHistoryRequest $request): JsonResponse
    {
        $result = $this->service->history($request->filters(), $request->cursorValue(), $request->integer('limit', 20), $this->actor($request), $this->decision($request));

        return response()->json(['data' => $result['rows'], 'meta' => ['next_cursor' => $result['next_cursor'], 'has_more' => $result['has_more']]]);
    }

    public function show(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->show($publicId, $this->actor($request), $this->decision($request)));
    }

    public function store(StoreDailyLogRequest $request): JsonResponse
    {
        $log = $this->service->create($request->payload(), $this->actor($request), $this->decision($request));

        return response()->json($log, 201, ['Location' => url("/api/v1/infant-daily-logs/{$log['public_id']}")]);
    }

    public function update(UpdateDailyLogRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->update($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function destroy(Request $request, string $publicId): Response
    {
        $this->service->delete($publicId, $this->actor($request), $this->decision($request));

        return response()->noContent();
    }

    public function storeEntry(StoreDailyLogEntryRequest $request): JsonResponse
    {
        $result = $this->service->addEntry($request->payload(), $this->actor($request), $this->decision($request));

        return response()->json($result['entry'], $result['replayed'] ? 200 : 201, $result['replayed'] ? ['Idempotency-Replayed' => 'true'] : []);
    }

    public function updateEntry(UpdateDailyLogRequest $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->updateEntry($publicId, $request->raw(), $this->actor($request), $this->decision($request)));
    }

    public function destroyEntry(Request $request, string $publicId): Response
    {
        $this->service->deleteEntry($publicId, $this->actor($request), $this->decision($request));

        return response()->noContent();
    }

    public function bulk(BulkDailyLogEntriesRequest $request): JsonResponse
    {
        return response()->json($this->service->bulk($request->payload(), $this->actor($request), $this->decision($request)), 201);
    }

    public function publish(Request $request, string $publicId): JsonResponse
    {
        return response()->json($this->service->publish($publicId, $this->actor($request), $this->decision($request)));
    }

    public function publishGroup(DailyLogGroupPublicationRequest $request): JsonResponse
    {
        $input = $request->payload();

        return response()->json(['published' => $this->service->publishGroup($input['group'], $input['date'], $this->actor($request), $this->decision($request))]);
    }

    private function decision(Request $request): PermissionDecision
    {
        $decision = $request->attributes->get('permission_decision');

        // Obligatoria: la deja `RequirePermission`; sin ella no se acota por ámbito.
        if (! $decision instanceof PermissionDecision) {
            throw new \LogicException('Falta la decisión de permiso de agenda_infantil.');
        }

        return $decision;
    }
}
