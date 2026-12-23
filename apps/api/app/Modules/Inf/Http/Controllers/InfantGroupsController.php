<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Inf\Application\InfantGroupService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Http\Requests\ListInfantGroupsRequest;
use App\Modules\Inf\Http\Requests\StoreInfantGroupRequest;
use App\Modules\Inf\Http\Requests\UpdateInfantGroupRequest;
use App\Modules\Inf\Http\Resources\InfantGroupResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §1.2 (1.18-a1, `REQ-INF-001`). El `public_id` de la ruta es el de `infant_groups`. */
class InfantGroupsController extends InfController
{
    public function index(ListInfantGroupsRequest $request, InfYears $years, GroupDirectory $groups): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $band = $request->ageBand();
        $rows = InfantGroup::query()->where('academic_year_id', $year->id)
            ->when($band !== null, fn ($query) => $query->where('age_band', $band))
            ->orderBy('id')->get();
        $groups->findManyById($rows->map(fn (InfantGroup $row): int => (int) $row->group_id)->values()->all());

        return new JsonResponse(['data' => InfantGroupResource::collection($rows)->resolve()]);
    }

    public function store(StoreInfantGroupRequest $request, InfantGroupService $service): JsonResponse
    {
        $row = $service->create($request->payload(), $this->actor($request));

        return (new InfantGroupResource($row))->response()->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-groups/{$row->public_id}"));
    }

    public function update(UpdateInfantGroupRequest $request, string $publicId, InfantGroupService $service): InfantGroupResource
    {
        $actor = $this->actor($request);
        $service->find($publicId, $actor);

        return new InfantGroupResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, InfantGroupService $service): Response
    {
        $service->delete($publicId, $this->actor($request));

        return response()->noContent();
    }
}
