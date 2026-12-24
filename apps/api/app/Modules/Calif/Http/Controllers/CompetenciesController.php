<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CompetencyService;
use App\Modules\Calif\Http\Requests\PutCompetencyDescriptorsRequest;
use App\Modules\Calif\Http\Requests\UpdateCompetencyRequest;
use App\Modules\Calif\Http\Resources\CompetencyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** REQ-CALIF/competencias-1.16-c.md §7 (1.16-c1): competencias y descriptores de un catálogo. */
class CompetenciesController extends CalifController
{
    public function update(UpdateCompetencyRequest $request, string $publicId, CompetencyService $service, CalifWriteRateLimit $rateLimit): CompetencyResource
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return new CompetencyResource($service->update($publicId, $request->payload(), $actor));
    }

    public function destroy(Request $request, string $publicId, CompetencyService $service, CalifWriteRateLimit $rateLimit): Response
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $service->delete($publicId, $actor);

        return response()->noContent();
    }

    public function descriptors(PutCompetencyDescriptorsRequest $request, string $publicId, CompetencyService $service, CalifWriteRateLimit $rateLimit): CompetencyResource
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return new CompetencyResource($service->putDescriptors($publicId, $request->items(), $actor));
    }
}
