<?php

namespace App\Modules\FamUnit\Http\Controllers;

use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Application\AutonomousExitAuthorizationService;
use App\Modules\FamUnit\Application\AutonomousExitViewContext;
use App\Modules\FamUnit\Application\FamilyRefs;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use App\Modules\FamUnit\Http\Requests\IndexAutonomousExitAuthorizationsRequest;
use App\Modules\FamUnit\Http\Requests\StoreAutonomousExitAuthorizationRequest;
use App\Modules\FamUnit\Http\Requests\WithdrawAutonomousExitAuthorizationRequest;
use App\Modules\FamUnit\Http\Resources\AutonomousExitAuthorizationResource;
use App\Support\Api\PagePaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-PRL/api.md §8.9.1 (1.14c, `REQ-FAM-UNIT-005`): autorizaciones de salida autónoma. Recurso `salida_autonoma`, solo ámbito
 * `todos`. Las lecturas no escriben fila `read` (`RN-PRL-31`).
 */
class AutonomousExitAuthorizationsController extends FamUnitController
{
    public function __construct(private readonly AutonomousExitAuthorizationService $service) {}

    public function index(IndexAutonomousExitAuthorizationsRequest $request, PersonDirectory $people, FamilyRefs $refs, AutonomousExitViewContext $view): JsonResponse
    {
        $students = null;

        // Una persona desconocida o de otro centro no coincide con nada.
        if ($request->list('student_person') !== []) {
            $students = array_values(array_filter(array_map(
                static fn (string $id): ?int => $people->findByPublicId($id)?->id,
                $request->list('student_person'),
            ), static fn (?int $id): bool => $id !== null));
        }

        $page = $this->service->listing($students, $request->list('status'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        $this->prepare($page->items(), $refs, $view);

        return PagePaginatedResponse::make($page, AutonomousExitAuthorizationResource::class)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $publicId, FamilyRefs $refs, AutonomousExitViewContext $view): JsonResponse
    {
        $authorization = $this->service->find($publicId);
        $this->prepare([$authorization], $refs, $view);

        return (new AutonomousExitAuthorizationResource($authorization))->response($request)->header('Cache-Control', 'no-store');
    }

    public function store(StoreAutonomousExitAuthorizationRequest $request, FamilyRefs $refs, AutonomousExitViewContext $view): JsonResponse
    {
        $authorization = $this->service->create($request->payload(), $this->actor($request));
        $this->prepare([$authorization], $refs, $view);

        return (new AutonomousExitAuthorizationResource($authorization))
            ->response()
            ->setStatusCode(201)
            ->header('Location', url("/api/v1/autonomous-exit-authorizations/{$authorization->public_id}"));
    }

    public function withdraw(WithdrawAutonomousExitAuthorizationRequest $request, string $publicId, FamilyRefs $refs, AutonomousExitViewContext $view): AutonomousExitAuthorizationResource
    {
        $this->service->find($publicId);
        $authorization = $this->service->withdraw($publicId, $this->actor($request), $request->notes());
        $this->prepare([$authorization], $refs, $view);

        return new AutonomousExitAuthorizationResource($authorization);
    }

    /**
     * Precarga por lote los nombres y claves públicas de las representaciones.
     *
     * @param  array<int, AutonomousExitAuthorization>  $rows
     */
    private function prepare(array $rows, FamilyRefs $refs, AutonomousExitViewContext $view): void
    {
        $view->authorizers = $this->service->authorizersOf(array_values(array_unique(array_map(static fn (AutonomousExitAuthorization $a): int => (int) $a->guardian_student_link_id, $rows))));

        $refs->preloadPersons(array_merge(
            array_map(static fn (AutonomousExitAuthorization $a): int => (int) $a->student_person_id, $rows),
            array_column($view->authorizers, 'person_id'),
        ));
        $refs->preloadActors(array_values(array_filter(array_merge(
            array_map(static fn (AutonomousExitAuthorization $a): int => (int) $a->recorded_by, $rows),
            array_map(static fn (AutonomousExitAuthorization $a): int => (int) $a->withdrawn_by, $rows),
        ))));
    }
}
