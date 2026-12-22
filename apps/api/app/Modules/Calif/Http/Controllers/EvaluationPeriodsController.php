<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CalifYears;
use App\Modules\Calif\Application\EvaluationPeriodService;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Http\Requests\IndexEvaluationPeriodsRequest;
use App\Modules\Calif\Http\Requests\StoreEvaluationPeriodRequest;
use App\Modules\Calif\Http\Requests\UpdateEvaluationPeriodRequest;
use App\Modules\Calif\Http\Resources\EvaluationPeriodResource;
use App\Support\Api\PagePaginatedResponse;
use App\Support\I18n\TranslationsValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-CALIF/api.md §2, períodos de evaluación (1.16-a). Permisos del recurso `configuracion_evaluacion` (solo `todos`).
 */
class EvaluationPeriodsController extends CalifController
{
    public function index(IndexEvaluationPeriodsRequest $request, CalifYears $years, EducationLevelDirectory $levels, AcademicPeriodDirectory $academicPeriods): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $levelFilter = $request->list('education_level');
        $levelIds = [];

        foreach ($levelFilter as $publicId) {
            $levelIds[] = $levels->findByPublicId($publicId)?->id;
        }

        $sort = $request->string('sort', 'position')->value();

        $page = EvaluationPeriod::query()
            ->where('academic_year_id', $year->id)
            ->when($levelFilter !== [], fn ($q) => $q->whereIn('education_level_id', array_values(array_filter($levelIds))))
            ->orderBy('position', str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25));

        // Precarga (memoizada) de lo que la representación resuelve por fila.
        $rows = collect($page->items());
        $levels->findManyById($rows->pluck('education_level_id')->map(fn ($id): int => (int) $id)->all());
        $academicPeriods->findManyById($rows->pluck('academic_period_id')->filter()->map(fn ($id): int => (int) $id)->values()->all());

        return PagePaginatedResponse::make($page, EvaluationPeriodResource::class);
    }

    public function store(StoreEvaluationPeriodRequest $request, TranslationsValidator $translations, EvaluationPeriodService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        $period = $service->create($request->payload($translations), $actor);

        return (new EvaluationPeriodResource($period))
            ->response()
            ->setStatusCode(201)
            ->header('Location', url("/api/v1/evaluation-periods/{$period->public_id}"));
    }

    public function show(Request $request, string $publicId, EvaluationPeriodService $service): EvaluationPeriodResource
    {
        return new EvaluationPeriodResource($service->find($publicId, $this->actor($request)));
    }

    public function update(UpdateEvaluationPeriodRequest $request, string $publicId, EvaluationPeriodService $service, CalifWriteRateLimit $rateLimit): EvaluationPeriodResource
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        // El recurso de la ruta se resuelve antes de validar el cuerpo: inexistente es `404`, no `422`.
        $service->find($publicId, $actor);

        return new EvaluationPeriodResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, EvaluationPeriodService $service, CalifWriteRateLimit $rateLimit): Response
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $service->delete($publicId, $actor);

        return response()->noContent();
    }
}
