<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Modules\Calif\Application\AcademicRecordService;
use App\Modules\Calif\Http\Resources\GradePresenter;
use App\Modules\Calif\Http\Resources\ResolvesCalif;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * REQ-CALIF/api.md §3 y §3.1 (1.16-b): historial académico. `publicId` es el de la ficha del alumno (`OPEN-CALIF-31`).
 */
class AcademicRecordController extends CalifController
{
    use ResolvesCalif;

    public function show(Request $request, string $publicId, AcademicRecordService $service, GradePresenter $presenter): JsonResponse
    {
        $year = $request->query('academic_year');

        $record = $service->record($publicId, is_string($year) && $year !== '' ? $year : null, $this->actor($request), $this->decision($request));

        return response()->json(['data' => [
            'student' => $publicId,
            'academic_years' => array_map(fn (array $y): array => [
                'academic_year' => $y['academic_year'],
                'academic_year_code' => $y['academic_year_code'],
                'enrollments' => array_map(fn (array $e): array => [
                    'enrollment' => $e['enrollment'],
                    'evaluations' => array_map(fn (array $v): array => [
                        'group_evaluation' => (string) $v['evaluation']->public_id,
                        'evaluation_period' => $v['evaluation_period']['public_id'],
                        'evaluation_period_name' => $this->resolvedName($v['evaluation_period']['name_translations']),
                        'evaluation_period_kind' => $v['evaluation_period']['kind'],
                        'group' => $v['group'],
                        'group_name' => $v['group_name'],
                    ] + ($v['staff'] ? ['published_at' => $v['evaluation']->published_at] : []) + [
                        'grades' => array_map(
                            fn (array $c): array => [
                                'subject' => $c['subject']->publicId,
                                'subject_code' => $c['subject']->code,
                                'subject_name' => $this->resolvedName($c['subject']->nameTranslations),
                            ] + $presenter->cell($c['grade'], $v['evaluation'], $record['scales']),
                            $v['grades'],
                        ),
                    ], $e['evaluations']),
                ], $y['enrollments']),
            ], $record['academic_years']),
        ]]);
    }
}
