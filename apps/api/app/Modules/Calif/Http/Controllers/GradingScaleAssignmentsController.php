<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CalifYears;
use App\Modules\Calif\Application\GradingScaleAssignmentService;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Http\Requests\IndexGradingScaleAssignmentsRequest;
use App\Modules\Calif\Http\Requests\StoreGradingScaleAssignmentRequest;
use App\Modules\Calif\Http\Requests\UpdateGradingScaleAssignmentRequest;
use App\Modules\Calif\Http\Resources\GradingScaleAssignmentResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-CALIF/api.md §2, asignación de escalas (1.16-a). Permisos del recurso `configuracion_evaluacion` (solo `todos`).
 */
class GradingScaleAssignmentsController extends CalifController
{
    public function index(IndexGradingScaleAssignmentsRequest $request, CalifYears $years, EducationLevelDirectory $levels, SubjectDirectory $subjects, GradingScaleDirectory $scales): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $levelFilter = $request->list('education_level');
        $subjectFilter = $request->list('subject');
        $levelIds = array_values(array_filter(array_map(fn (string $p): ?int => $levels->findByPublicId($p)?->id, $levelFilter)));
        $subjectIds = array_values(array_filter(array_map(fn (string $p): ?int => $subjects->findByPublicId($p)?->id, $subjectFilter)));
        $sort = $request->string('sort', 'created_at')->value();

        $page = GradingScaleAssignment::query()
            ->where('academic_year_id', $year->id)
            ->when($levelFilter !== [], fn ($q) => $q->whereIn('education_level_id', $levelIds))
            ->when($subjectFilter !== [], fn ($q) => $q->whereIn('subject_id', $subjectIds))
            ->orderBy('created_at', str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25));

        $rows = collect($page->items());
        $levels->findManyById($rows->pluck('education_level_id')->all());
        $subjects->findManyById($rows->pluck('subject_id')->filter()->values()->all());
        $scales->findManyById($rows->pluck('grading_scale_id')->all());

        return PagePaginatedResponse::make($page, GradingScaleAssignmentResource::class);
    }

    public function store(StoreGradingScaleAssignmentRequest $request, GradingScaleAssignmentService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return (new GradingScaleAssignmentResource($service->create($request->payload(), $actor)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateGradingScaleAssignmentRequest $request, string $publicId, GradingScaleAssignmentService $service, CalifWriteRateLimit $rateLimit): GradingScaleAssignmentResource
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return new GradingScaleAssignmentResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, GradingScaleAssignmentService $service, CalifWriteRateLimit $rateLimit): Response
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $service->delete($publicId, $actor);

        return response()->noContent();
    }
}
