<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\ComponentService;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Http\Requests\PutComponentGradesRequest;
use App\Modules\Calif\Http\Requests\PutComponentsRequest;
use App\Modules\Calif\Http\Resources\GradePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/api.md §3 (1.16-b): elementos ponderados de una clase y sus notas. Permisos del recurso `calificacion`.
 */
class ComponentsController extends CalifController
{
    public function show(Request $request, string $publicId, string $subjectPublicId, ComponentService $service, GradePresenter $presenter): JsonResponse
    {
        $view = $service->view($publicId, $subjectPublicId, $this->actor($request), $this->decision($request));

        return response()->json(['data' => $this->evaluationKeys($view['evaluation']) + [
            'subject' => $view['subject']->publicId,
            'scale' => $view['scale'] === null ? null : $presenter->scale($view['scale']),
            'components' => $this->components($view['components']),
            'rows' => $view['rows'],
        ]]);
    }

    public function update(PutComponentsRequest $request, string $publicId, string $subjectPublicId, GradeService $grades, ComponentService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $decision = $this->decision($request);

        // `RN-CALIF-34`: el par de la ruta antes de leer el cuerpo.
        $class = $grades->writableClass($publicId, $subjectPublicId, $actor, $decision);
        $result = $service->writeComponents($class, $request->items(), $actor, $decision);

        return response()->json(['data' => $this->evaluationKeys($result['evaluation']) + [
            'subject' => $class['subject']->publicId,
            'components' => $this->components($result['components']),
        ]]);
    }

    public function updateGrades(PutComponentGradesRequest $request, string $publicId, string $subjectPublicId, GradeService $grades, ComponentService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $decision = $this->decision($request);

        $class = $grades->writableClass($publicId, $subjectPublicId, $actor, $decision);
        $result = $service->writeGrades($class, $request->items(), $actor, $decision);

        return response()->json(['data' => $this->evaluationKeys($result['evaluation']) + [
            'subject' => $class['subject']->publicId,
            'rows' => $result['rows'],
        ]]);
    }

    /**
     * @param  list<GradingComponent>  $components
     * @return list<array{public_id: string, name: string, weight: int, position: int}>
     */
    private function components(array $components): array
    {
        return array_map(static fn (GradingComponent $c): array => [
            'public_id' => (string) $c->public_id,
            'name' => (string) $c->name,
            'weight' => (int) $c->weight,
            'position' => (int) $c->position,
        ], $components);
    }
}
