<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\InfantRatioStatus;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Http\Requests\RatioStatusRequest;
use Illuminate\Http\JsonResponse;

/** REQ-INF/api.md §1.4 (1.18-a1, `REQ-INF-001`). Sin paginar. */
class InfantRatioStatusController extends InfController
{
    public function __invoke(RatioStatusRequest $request, InfYears $years, InfantRatioStatus $status): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));

        return new JsonResponse(['data' => $status->forYear($year, $status->date($request->requestedDate()))]);
    }
}
