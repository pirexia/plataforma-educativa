<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CompetencyResultService;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Application\GroupEvaluationTransitionService;
use App\Modules\Calif\Application\ScaleResolver;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Modules\Calif\Http\Requests\CloseGroupEvaluationRequest;
use App\Modules\Calif\Http\Requests\IndexGroupEvaluationsRequest;
use App\Modules\Calif\Http\Requests\IndexGroupEvaluationTransitionsRequest;
use App\Modules\Calif\Http\Requests\OpenGroupEvaluationsRequest;
use App\Modules\Calif\Http\Requests\ReopenGroupEvaluationRequest;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Calif\Http\Resources\GroupEvaluationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/api.md §2, evaluaciones de grupo (1.16-a) y §3, sus transiciones (1.16-b). Permisos del recurso `evaluacion`.
 */
class GroupEvaluationsController extends CalifController
{
    public function index(IndexGroupEvaluationsRequest $request, GroupEvaluationService $service, GroupEvaluationTransitionService $transitions): JsonResponse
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
        $approvable = $transitions->approvable(array_values($page->items()), $this->actor($request));
        $competencies = app(CompetencyResultService::class)->available(array_values($page->items()), $this->actor($request));
        $reportCards = $transitions->reportCardActions(array_values($page->items()), $this->actor($request));

        return response()->json([
            'data' => array_map(
                static fn (GroupEvaluation $e): array => (new GroupEvaluationResource($e, $result['periods'][(int) $e->evaluation_period_id], $approvable[(int) $e->id], $competencies[(int) $e->id], $reportCards[(int) $e->id]))->resolve($request),
                $page->items(),
            ),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $publicId, GroupEvaluationService $service): JsonResponse
    {
        return $this->detail($request, $service->find($publicId, $this->actor($request), $this->decision($request)));
    }

    public function close(CloseGroupEvaluationRequest $request, string $publicId, GroupEvaluationTransitionService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        // `RN-CALIF-09`: el ámbito de la ruta antes de leer el cuerpo.
        $evaluation = $service->actionable($publicId, $actor, $this->decision($request));

        return $this->detail($request, $service->close($evaluation, $request->confirmMissing(), $actor));
    }

    public function reopen(ReopenGroupEvaluationRequest $request, string $publicId, GroupEvaluationTransitionService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $evaluation = $service->actionable($publicId, $actor, $this->decision($request));

        return $this->detail($request, $service->reopen($evaluation, $request->reason(), $actor));
    }

    public function publish(Request $request, string $publicId, GroupEvaluationTransitionService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $evaluation = $service->actionable($publicId, $actor, $this->decision($request));

        return $this->detail($request, $service->publish($evaluation, $actor));
    }

    public function publishPeriod(Request $request, string $publicId, GroupEvaluationTransitionService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        return response()->json($service->publishPeriod($publicId, $actor, $this->decision($request)));
    }

    public function transitions(IndexGroupEvaluationTransitionsRequest $request, string $publicId, GroupEvaluationTransitionService $service): JsonResponse
    {
        $result = $service->history($publicId, $request->integer('per_page', 25), $this->actor($request), $this->decision($request));
        $page = $result['page'];

        return response()->json([
            'data' => array_map(static fn (GroupEvaluationTransition $t): array => [
                'kind' => $t->kind,
                'occurred_at' => $t->occurred_at,
                'missing_grades' => $t->missing_grades,
            ] + ($result['detailed'] ? ['reason' => $t->reason, 'actor' => $result['actors'][(int) $t->actor_id] ?? ''] : []), $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function open(OpenGroupEvaluationsRequest $request, string $publicId, GroupEvaluationService $service, GroupDirectory $groups, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);

        $result = $service->open($publicId, $request->groups(), $actor, $this->decision($request));
        $groups->findManyById(array_map(static fn ($e): int => (int) $e->group_id, $result['evaluations']));
        $approvable = app(GroupEvaluationTransitionService::class)->approvable($result['evaluations'], $actor);
        $competencies = app(CompetencyResultService::class)->available($result['evaluations'], $actor);
        $reportCards = app(GroupEvaluationTransitionService::class)->reportCardActions($result['evaluations'], $actor);

        return response()->json([
            'data' => array_map(
                static fn (GroupEvaluation $e): array => (new GroupEvaluationResource($e, $result['period'], $approvable[(int) $e->id], $competencies[(int) $e->id], $reportCards[(int) $e->id]))->resolve($request),
                $result['evaluations'],
            ),
            'meta' => ['created' => $result['created']],
        ]);
    }

    /** El detalle de `GET /group-evaluations/{id}`, que es también la respuesta de las transiciones (api.md §3.1). */
    private function detail(Request $request, GroupEvaluation $evaluation): JsonResponse
    {
        $service = app(GroupEvaluationService::class);
        $taken = app(SubjectDirectory::class)->subjectsOfGroup((int) $evaluation->group_id);
        $scaleIds = app(ScaleResolver::class)->scaleIds($service->educationLevelOf($evaluation), array_map(static fn ($s): int => $s->id, $taken));
        $summaries = app(GradingScaleDirectory::class)->findManyById(array_values(array_unique(array_filter($scaleIds))));
        $presenter = app(GradePresenter::class);
        $period = $service->periodsById([(int) $evaluation->evaluation_period_id])[(int) $evaluation->evaluation_period_id];
        $actor = $this->actor($request);
        $access = app(GradeService::class)->subjectAccess($evaluation, $taken, $actor);
        $canApprove = app(GroupEvaluationTransitionService::class)->approvable([$evaluation], $actor)[(int) $evaluation->id];

        $competencies = app(CompetencyResultService::class)->available([$evaluation], $actor)[(int) $evaluation->id];

        $reportCards = app(GroupEvaluationTransitionService::class)->reportCardActions([$evaluation], $actor)[(int) $evaluation->id];

        return response()->json((new GroupEvaluationResource($evaluation, $period, $canApprove, $competencies, $reportCards, array_map(
            static fn ($s): array => $presenter->subject($s, $summaries[$scaleIds[$s->id] ?? 0] ?? null) + $access[$s->id],
            $taken,
        )))->resolve($request));
    }
}
