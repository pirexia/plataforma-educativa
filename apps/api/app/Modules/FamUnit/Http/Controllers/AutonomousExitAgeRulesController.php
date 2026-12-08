<?php

namespace App\Modules\FamUnit\Http\Controllers;

use App\Modules\FamUnit\Application\AutonomousExitAgeRuleService;
use App\Modules\FamUnit\Application\FamilyRefs;
use App\Modules\FamUnit\Http\Requests\PutAutonomousExitAgeRuleRequest;
use App\Modules\FamUnit\Http\Resources\AutonomousExitAgeRuleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * REQ-PRL/api.md §8.9.2 (1.14c): reglas de edad por etapa. `{stage}` es un código del catálogo (`ADR-051`). Colección sin
 * paginar: como mucho una fila por etapa.
 */
class AutonomousExitAgeRulesController extends FamUnitController
{
    public function __construct(private readonly AutonomousExitAgeRuleService $service) {}

    public function index(Request $request, FamilyRefs $refs): JsonResponse
    {
        $rules = $this->service->all();
        $refs->preloadActors(array_values(array_filter($rules->map(static fn ($rule): int => (int) $rule->updated_by)->all())));

        return new JsonResponse(['data' => AutonomousExitAgeRuleResource::collection($rules)->resolve($request)]);
    }

    public function update(PutAutonomousExitAgeRuleRequest $request, string $stage): JsonResponse
    {
        // La etapa se comprueba antes que el cuerpo: con una etapa no admitida no hay cuerpo que corregir.
        $this->service->assertStageAllowed($stage);
        $rule = $this->service->put($stage, $request->minAgeYears());

        // `PUT` responde siempre `200`, también cuando crea.
        return (new AutonomousExitAgeRuleResource($rule))->response($request)->setStatusCode(200);
    }

    public function destroy(string $stage): Response
    {
        $this->service->delete($stage);

        return response()->noContent();
    }
}
