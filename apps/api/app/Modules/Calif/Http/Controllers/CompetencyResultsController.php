<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GradingScaleValueSummary;
use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\CompetencyResultService;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Modules\Calif\Http\Requests\PutCompetencyResultsRequest;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Calif\Http\Resources\ResolvesCalif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/competencias-1.16-c.md §7 (1.16-c2): rejilla y escritura de las valoraciones por competencia. Permisos del
 * recurso `evaluacion_competencias`.
 */
class CompetencyResultsController extends CalifController
{
    use ResolvesCalif;

    public function grid(Request $request, string $publicId, CompetencyResultService $service, GradePresenter $presenter): JsonResponse
    {
        $grid = $service->grid($publicId, $this->actor($request), $this->decision($request));
        $competencies = $grid['competencies'];
        $labels = $this->labels($grid['scale']);

        return response()->json(['data' => $this->evaluationKeys($grid['evaluation']) + [
            'writable' => $grid['writable'],
            'grading_scale' => $presenter->scale($grid['scale']),
            'competencies' => array_map(fn (Competency $c): array => [
                'public_id' => $c->public_id,
                'code' => $c->code,
                ...$this->resolvedText('name', $c->name_translations),
                'descriptors' => $c->descriptors->map(fn (CompetencyDescriptor $d): array => [
                    'code' => $d->code,
                    ...$this->resolvedText('description', $d->description_translations),
                ])->values()->all(),
            ], $competencies),
            'enrollments' => array_map(function (array $row) use ($competencies, $labels): array {
                $results = [];

                foreach ($competencies as $competency) {
                    $result = $row['results'][(int) $competency->id] ?? null;

                    if ($result !== null) {
                        $results[] = ['competency' => $competency->public_id] + ($labels[(int) $result->scale_value_id] ?? ['scale_value' => null, 'label' => null]);
                    }
                }

                return [
                    'enrollment' => $row['entry']->publicId,
                    'student_name' => $row['name'],
                    'enrollment_active' => $row['active'],
                    'results' => $results,
                ];
            }, $grid['rows']),
        ]]);
    }

    public function update(PutCompetencyResultsRequest $request, string $publicId, CompetencyResultService $service, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $decision = $this->decision($request);

        // `RN-CALIF-94`: el ámbito de la ruta antes de leer el cuerpo.
        $evaluation = $service->writable($publicId, $actor, $decision);
        $written = $service->write($evaluation, $request->items(), $actor, $decision);
        $labels = $this->labels($written['scale']);

        return response()->json(['data' => $this->evaluationKeys($written['evaluation']) + [
            'results' => array_map(static fn (array $item): array => [
                'enrollment' => $item['enrollment']->publicId,
                'competency' => $item['competency']->public_id,
            ] + ($item['value'] === null ? ['scale_value' => null, 'label' => null] : $labels[$item['value']]), $written['results']),
        ]]);
    }

    /** @return array<int, array{scale_value: string, label: string}> por id interno del valor */
    private function labels(GradingScaleSummary $scale): array
    {
        $labels = [];

        foreach ($scale->values as $value) {
            /** @var GradingScaleValueSummary $value */
            $labels[$value->id] = ['scale_value' => $value->publicId, 'label' => $this->resolvedName($value->labelTranslations)];
        }

        return $labels;
    }
}
