<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\ReportCardDownloadRateLimit;
use App\Modules\Calif\Application\ReportCardService;
use App\Modules\Calif\Http\Requests\IndexReportCardsRequest;
use App\Modules\Calif\Http\Resources\ReportCardPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REQ-CALIF/api.md §4 (1.17-a): boletines y su descarga. */
class ReportCardsController extends CalifController
{
    public function index(IndexReportCardsRequest $request, ReportCardService $service, ReportCardPresenter $presenter): JsonResponse
    {
        $page = $service->list($request->academicYear(), [
            'group_evaluation' => $request->list('group_evaluation'),
            'student' => $request->list('student'),
            'status' => $request->list('status'),
            'locale' => $request->list('locale'),
            'sort' => $request->string('sort', '-created_at')->value(),
            'per_page' => $request->integer('per_page', 25),
        ], $this->actor($request), $this->decision($request));

        return response()->json([
            'data' => $presenter->cards(array_values($page->items()), $this->actor($request), $this->decision($request)),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $publicId, ReportCardService $service, ReportCardPresenter $presenter): JsonResponse
    {
        $actor = $this->actor($request);
        $decision = $this->decision($request);

        return response()->json($presenter->cards([$service->find($publicId, $actor, $decision)], $actor, $decision)[0]);
    }

    public function download(Request $request, string $publicId, ReportCardService $service, ReportCardDownloadRateLimit $limit): JsonResponse
    {
        $limit->hit((int) $this->actor($request)->id);

        return response()->json($service->download($publicId, $this->actor($request), $this->decision($request)));
    }
}
