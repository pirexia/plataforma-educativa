<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Application\ScaleResolver;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Http\Requests\IndexGroupEvaluationsRequest;
use App\Modules\Calif\Http\Requests\OpenGroupEvaluationsRequest;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Calif\Http\Resources\GroupEvaluationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/api.md §2, evaluaciones de grupo (1.16-a). Permisos del recurso `evaluacion`.
 */
class GroupEvaluationsController extends CalifController
{
    public function index(IndexGroupEvaluationsRequest $request, GroupEvaluationService $service): JsonResponse
    {
        $result = $service->list($request->academicYear(), [
            'evaluation_period' => $request->list('evaluation_period'),
            'group' => $request->list('group'),
            'status' => $request->list('status'),
            'published' => $request->published(),
            'sort' => $request->string('sort', 'created_at')->value(),
            'per_page' => $request->integer('per_page', 25),
        ], $this->actor($request), $this->decision($request));

        $page = $result['page'];

        return response()->json([
            'data' => array_map(
                static fn (GroupEvaluation $e): array => (new GroupEvaluationResource($e, $result['periods'][(int) $e->evaluation_period_id]))->resolve($request),
                $page->items(),
            ),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $publicId, GroupEvaluationService $service, SubjectDirectory $subjects, GradingScaleDirectory $scales, ScaleResolver $resolver, GradePresenter $presenter): JsonResponse
    {
        $evaluation = $service->find($publicId, $this->actor($request), $this->decision($request));
        $taken = $subjects->subjectsOfGroup((int) $evaluation->group_id);
        $scaleIds = $resolver->scaleIds($service->educationLevelOf($evaluation), array_map(static fn ($s): int => $s->id, $taken));
        $summaries = $scales->findManyById(array_values(array_unique(array_filter($scaleIds))));
        $period = $service->periodPublicIds([(int) $evaluation->evaluation_period_id])[(int) $evaluation->evaluation_period_id];

        return response()->json((new GroupEvaluationResource($evaluation, $period, array_map(
            static fn ($s): array => $presenter->subject($s, $summaries[$scaleIds[$s->id] ?? 0] ?? null),
            $taken,
        )))->resolve($request));
    }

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
