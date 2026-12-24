<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CalifYears;
use App\Modules\Calif\Application\CompetencyCatalogService;
use App\Modules\Calif\Application\CompetencyService;
use App\Modules\Calif\Application\CompetencyTemplateImportService;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Http\Requests\IndexCompetencyCatalogsRequest;
use App\Modules\Calif\Http\Requests\StoreCompetencyCatalogRequest;
use App\Modules\Calif\Http\Requests\StoreCompetencyRequest;
use App\Modules\Calif\Http\Requests\UpdateCompetencyCatalogRequest;
use App\Modules\Calif\Http\Resources\CompetencyCatalogResource;
use App\Modules\Calif\Http\Resources\CompetencyResource;
use App\Support\Api\PagePaginatedResponse;
use App\Support\I18n\TranslationsValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-CALIF/competencias-1.16-c.md §7 (1.16-c1): catálogo de competencias por etapa. Permisos del recurso
 * `configuracion_evaluacion` (solo `todos`, §8).
 */
class CompetencyCatalogsController extends CalifController
{
    public function index(IndexCompetencyCatalogsRequest $request, CalifYears $years, EducationLevelDirectory $levels): JsonResponse
    {
        $year = $years->forListing($request->academicYear(), $this->actor($request));
        $levelFilter = $request->list('education_level');
        $levelIds = array_values(array_filter(array_map(fn (string $p): ?int => $levels->findByPublicId($p)?->id, $levelFilter)));
        $sort = $request->string('sort', 'created_at')->value();

        $page = CompetencyCatalog::query()
            ->where('academic_year_id', $year->id)
            ->when($levelFilter !== [], fn ($q) => $q->whereIn('education_level_id', $levelIds))
            ->orderBy('created_at', str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25));

        $levels->findManyById(collect($page->items())->pluck('education_level_id')->all());

        return PagePaginatedResponse::make($page, CompetencyCatalogResource::class);
    }

    public function show(Request $request, string $publicId, CompetencyCatalogService $service): CompetencyCatalogResource
    {
        return (new CompetencyCatalogResource($service->find($publicId, $this->actor($request))))->withCompetencies();
    }

    public function store(StoreCompetencyCatalogRequest $request, CompetencyCatalogService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return (new CompetencyCatalogResource($service->create($request->payload(), $actor)))
            ->withCompetencies()
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCompetencyCatalogRequest $request, string $publicId, CompetencyCatalogService $service, CalifWriteRateLimit $rateLimit): CompetencyCatalogResource
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return (new CompetencyCatalogResource($service->update($publicId, $request->payload(), $actor)))->withCompetencies();
    }

    public function destroy(Request $request, string $publicId, CompetencyCatalogService $service, CalifWriteRateLimit $rateLimit): Response
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $service->delete($publicId, $actor);

        return response()->noContent();
    }

    public function import(Request $request, string $publicId, CompetencyTemplateImportService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return response()->json($service->import($publicId, $actor));
    }

    public function storeCompetency(StoreCompetencyRequest $request, string $publicId, CompetencyService $service, TranslationsValidator $translations, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return (new CompetencyResource($service->create($publicId, $request->payload($translations), $actor)))
            ->response()
            ->setStatusCode(201);
    }
}
