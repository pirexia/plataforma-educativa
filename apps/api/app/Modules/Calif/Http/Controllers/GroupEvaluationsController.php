<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Http\Requests\OpenGroupEvaluationsRequest;
use App\Modules\Calif\Http\Resources\GroupEvaluationResource;
use Illuminate\Http\JsonResponse;

/**
 * REQ-CALIF/api.md §2, evaluaciones de grupo (1.16-a). Permisos del recurso `evaluacion`.
 */
class GroupEvaluationsController extends CalifController
{
    public function open(OpenGroupEvaluationsRequest $request, string $publicId, GroupEvaluationService $service, GroupDirectory $groups, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        $result = $service->open($publicId, $request->groups(), $actor, $this->decision($request));
        $groups->findManyById(array_map(static fn ($e): int => (int) $e->group_id, $result['evaluations']));

        return response()->json([
            'data' => array_map(
                static fn (GroupEvaluation $e): array => (new GroupEvaluationResource($e, $result['period']))->resolve($request),
                $result['evaluations'],
            ),
            'meta' => ['created' => $result['created']],
        ]);
    }
}
