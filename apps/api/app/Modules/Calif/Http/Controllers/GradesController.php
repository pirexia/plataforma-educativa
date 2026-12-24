<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\CalifWriteRateLimit;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Http\Requests\PutGradesRequest;
use App\Modules\Calif\Http\Resources\GradePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/api.md §2, calificaciones (1.16-a). Permisos del recurso `calificacion`.
 */
class GradesController extends CalifController
{
    public function grid(Request $request, string $publicId, GradeService $service, GradePresenter $presenter): JsonResponse
    {
        $subject = $request->query('subject');

        $grid = $service->grid($publicId, is_string($subject) && $subject !== '' ? $subject : null, $this->actor($request), $this->decision($request));
        $evaluation = $grid['evaluation'];

        return response()->json(['data' => $this->evaluationKeys($evaluation) + [
            'subjects' => array_map(
                fn ($s): array => $presenter->subject($s, $grid['scales'][$grid['scaleIds'][$s->id] ?? 0] ?? null),
                $grid['subjects'],
            ),
            'enrollments' => array_map(fn (array $row): array => [
                'enrollment' => $row['entry']->publicId,
                'student_name' => $row['name'],
                'enrollment_active' => $row['active'],
                'grades' => array_map(
                    fn (array $cell): array => ['subject' => $cell['subject']->publicId] + $presenter->cell($cell['grade'], $evaluation, $grid['scales'])
                        + (array_key_exists('calculated_value', $cell) ? ['calculated_value' => $cell['calculated_value']] : []),
                    $row['cells'],
                ),
            ], $grid['rows']),
        ]]);
    }

    public function update(PutGradesRequest $request, string $publicId, string $subjectPublicId, GradeService $service, GradePresenter $presenter, CalifWriteRateLimit $rateLimit): JsonResponse
    {
        $actor = $this->actor($request);
        $rateLimit->hit((int) $actor->id);
        $decision = $this->decision($request);

        // `RN-CALIF-34`: el par de la ruta antes de leer el cuerpo.
        $class = $service->writableClass($publicId, $subjectPublicId, $actor, $decision);
        $result = $service->write($class, $request->items(), $actor, $decision);

        return response()->json(['data' => $this->evaluationKeys($result['evaluation']) + [
            'subject' => $class['subject']->publicId,
            'grades' => array_map(
                fn (array $row): array => ['enrollment' => $row['enrollment']->publicId] + $presenter->cell($row['grade'], $result['evaluation'], $result['scales']),
                $result['grades'],
            ),
        ]]);
    }

    public function show(Request $request, string $publicId, GradeService $service, GradePresenter $presenter): JsonResponse
    {
        $detail = $service->detail($publicId, $this->actor($request), $this->decision($request));
        $grade = $detail['grade'];
        $scale = $detail['scales'][(int) $grade->grading_scale_id] ?? null;

        return response()->json($this->evaluationKeys($detail['evaluation']) + [
            'enrollment' => $detail['entry']?->publicId,
            'student_name' => $detail['name'],
            'subject' => $detail['subject']?->publicId,
            'grading_scale' => $scale?->publicId,
        ] + $presenter->cell($grade, $detail['evaluation'], $detail['scales'])
            + (array_key_exists('calculated_value', $detail) ? ['calculated_value' => $detail['calculated_value']] : []) + [
                'created_at' => $grade->created_at,
                'updated_at' => $grade->updated_at,
            ]);
    }
}
