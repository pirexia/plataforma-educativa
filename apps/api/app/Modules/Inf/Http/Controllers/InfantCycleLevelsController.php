<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Inf\Application\InfantCycleLevelService;
use App\Modules\Inf\Application\InfYears;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Http\Requests\ListByYearRequest;
use App\Modules\Inf\Http\Requests\StoreInfantCycleLevelRequest;
use App\Modules\Inf\Http\Requests\UpdateInfantCycleLevelRequest;
use App\Modules\Inf\Http\Resources\InfantCycleLevelResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-INF/api.md §1.1 (1.18-a1, `REQ-INF-001`). Permisos `ciclo_infantil.*` (solo `todos`). */
class InfantCycleLevelsController extends InfController
{
    public function index(ListByYearRequest $request, InfYears $years, EducationLevelDirectory $levels): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $rows = InfantCycleLevel::query()->where('academic_year_id', $year->id)->orderBy('id')->get();
        // Precarga (memoizada) de lo que la representación resuelve por fila.
        $levels->findManyById($rows->map(fn (InfantCycleLevel $row): int => (int) $row->education_level_id)->values()->all());

        return new JsonResponse(['data' => InfantCycleLevelResource::collection($rows)->resolve()]);
    }

    public function store(StoreInfantCycleLevelRequest $request, InfantCycleLevelService $service): JsonResponse
    {
        $row = $service->create($request->payload(), $this->actor($request));

        return (new InfantCycleLevelResource($row))->response()->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-cycle-levels/{$row->public_id}"));
    }

    public function show(Request $request, string $publicId, InfantCycleLevelService $service): InfantCycleLevelResource
    {
        return new InfantCycleLevelResource($service->find($publicId, $this->actor($request)));
    }

    public function update(UpdateInfantCycleLevelRequest $request, string $publicId, InfantCycleLevelService $service): InfantCycleLevelResource
    {
        $actor = $this->actor($request);
        // El recurso de la ruta se resuelve antes de validar el cuerpo: inexistente es `404`, no `422`.
        $service->find($publicId, $actor);

        return new InfantCycleLevelResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, InfantCycleLevelService $service): Response
    {
        $service->delete($publicId, $this->actor($request));

        return response()->noContent();
    }
}
