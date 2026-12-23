<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\InfantRatioRecordService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Http\Requests\ListInfantRatioRecordsRequest;
use App\Modules\Inf\Http\Resources\InfantRatioRecordResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;

/** REQ-INF/api.md §1.6 (1.18-a2, `REQ-INF-001`). Permiso `ciclo_infantil.leer`; ningún verbo escribe. */
class InfantRatioRecordsController extends InfController
{
    public function index(ListInfantRatioRecordsRequest $request, InfantRatioRecordService $service, InfYears $years): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $page = $service->page($year, $request->filters(), $request->descending(), max(1, $request->integer('page', 1)), $request->integer('per_page', 25));
        $service->attachViews(array_values($page->items()));

        return PagePaginatedResponse::make($page, InfantRatioRecordResource::class);
    }
}
