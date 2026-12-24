<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\ReportCardRunService;
use App\Modules\Calif\Http\Requests\IndexReportCardRunsRequest;
use App\Modules\Calif\Http\Requests\StoreReportCardRunRequest;
use App\Modules\Calif\Http\Resources\ReportCardPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REQ-CALIF/api.md §4 (1.17-a): emisiones de boletines. */
class ReportCardRunsController extends CalifController
{
    public function store(StoreReportCardRunRequest $request, ReportCardRunService $service, ReportCardPresenter $presenter, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        [$evaluation, $period] = $request->targets();

        $runs = $service->request($evaluation, $period, $actor, $this->decision($request));

        return response()->json(['data' => $presenter->runs($runs)], 202);
    }

    public function index(IndexReportCardRunsRequest $request, ReportCardRunService $service, ReportCardPresenter $presenter): JsonResponse
    {
        $page = $service->list($request->academicYear(), [
            'group_evaluation' => $request->list('group_evaluation'),
            'status' => $request->list('status'),
            'sort' => $request->string('sort', '-created_at')->value(),
            'per_page' => $request->integer('per_page', 25),
        ], $this->actor($request), $this->decision($request));

        return response()->json([
            'data' => $presenter->runs(array_values($page->items())),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $publicId, ReportCardRunService $service, ReportCardPresenter $presenter): JsonResponse
    {
        return response()->json($presenter->runs([$service->find($publicId, $this->actor($request), $this->decision($request))])[0]);
    }
}
