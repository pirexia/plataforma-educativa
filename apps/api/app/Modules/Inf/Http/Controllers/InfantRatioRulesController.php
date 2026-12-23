<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Inf\Application\InfantRatioRuleService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use App\Modules\Inf\Http\Requests\ListByYearRequest;
use App\Modules\Inf\Http\Requests\StoreInfantRatioRuleRequest;
use App\Modules\Inf\Http\Requests\UpdateInfantRatioRuleRequest;
use App\Modules\Inf\Http\Resources\InfantRatioRuleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §1.3 (1.18-a1, `REQ-INF-001`). */
class InfantRatioRulesController extends InfController
{
    public function index(ListByYearRequest $request, InfYears $years): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));

        $rows = InfantRatioRule::query()->where('academic_year_id', $year->id)->orderBy('age_band')->get();

        return new JsonResponse(['data' => InfantRatioRuleResource::collection($rows)->resolve()]);
    }

    public function store(StoreInfantRatioRuleRequest $request, InfantRatioRuleService $service): JsonResponse
    {
        $row = $service->create($request->payload(), $this->actor($request));

        return (new InfantRatioRuleResource($row))->response()->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-ratio-rules/{$row->public_id}"));
    }

    public function update(UpdateInfantRatioRuleRequest $request, string $publicId, InfantRatioRuleService $service): InfantRatioRuleResource
    {
        $actor = $this->actor($request);
        $service->find($publicId, $actor);

        return new InfantRatioRuleResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, InfantRatioRuleService $service): Response
    {
        $service->delete($publicId, $this->actor($request));

        return response()->noContent();
    }
}
