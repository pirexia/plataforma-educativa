<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GradingScaleValueSummary;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Calif\Application\CalifDecimal;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GroupEvaluation;

/**
 * REQ-CALIF/api.md §2 (1.16-a): representación de calificaciones, asignaturas y escalas. Solo `public_id` (`ADR-029`),
 * decimales como cadena con las cifras de la escala (`RN-CALIF-06`), `is_passing` derivado (`RN-CALIF-36`).
 */
class GradePresenter
{
    use ResolvesCalif;

    /**
     * @param  array<int, GradingScaleSummary>  $scales  por id; la de la nota, no la que hoy resuelva la asignatura
     * @return array<string, mixed>
     */
    public function cell(?Grade $grade, GroupEvaluation $evaluation, array $scales): array
    {
        $scale = $grade === null ? null : ($scales[(int) $grade->grading_scale_id] ?? null);
        $numeric = $grade?->numeric_value === null ? null : CalifDecimal::hundredths((string) $grade->numeric_value);
        $scaleValueId = $grade?->scale_value_id === null ? null : (int) $grade->scale_value_id;
        $value = $scale === null ? null : $this->find($scale, $scaleValueId, $numeric);

        return [
            'public_id' => $grade?->public_id,
            'value' => $numeric === null || $scale === null ? null : CalifDecimal::format($numeric, (int) $scale->decimals),
            'scale_value' => $scaleValueId === null ? null : $value?->publicId,
            'label' => $value === null ? null : $this->resolvedName($value->labelTranslations),
            'is_passing' => $scale?->isPassing($grade->numeric_value === null ? null : (string) $grade->numeric_value, $scaleValueId),
            'comment' => $grade?->comment,
            'status' => $evaluation->status === 'cerrada' ? 'definitiva' : 'provisional',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function subject(SubjectSummary $subject, ?GradingScaleSummary $scale): array
    {
        return [
            'public_id' => $subject->publicId,
            'code' => $subject->code,
            'name' => $this->resolvedName($subject->nameTranslations),
            'grading_scale' => $scale === null ? null : $this->scale($scale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function scale(GradingScaleSummary $scale): array
    {
        $decimals = (int) $scale->decimals;
        $format = static function (?string $stored) use ($decimals): ?string {
            $hundredths = CalifDecimal::hundredths($stored);

            return $hundredths === null ? null : CalifDecimal::format($hundredths, $decimals);
        };

        return [
            'public_id' => $scale->publicId,
            'scale_type' => $scale->scaleType,
            'min_value' => $format($scale->minValue),
            'max_value' => $format($scale->maxValue),
            'decimals' => $scale->decimals,
            'passing_min_value' => $format($scale->passingMinValue),
            'values' => array_map(fn (GradingScaleValueSummary $v): array => [
                'public_id' => $v->publicId,
                'code' => $v->code,
                'label' => $this->resolvedName($v->labelTranslations),
                'is_passing' => $v->isPassing,
                'range_min' => $format($v->rangeMin),
                'range_max' => $format($v->rangeMax),
            ], $scale->values),
        ];
    }

    /** El valor elegido (cualitativa) o el tramo que contiene la nota (mixta, `RN-ACAD-85`). */
    private function find(GradingScaleSummary $scale, ?int $scaleValueId, ?int $numeric): ?GradingScaleValueSummary
    {
        foreach ($scale->values as $value) {
            if ($scaleValueId !== null) {
                if ($value->id === $scaleValueId) {
                    return $value;
                }

                continue;
            }

            $min = CalifDecimal::hundredths($value->rangeMin);
            $max = CalifDecimal::hundredths($value->rangeMax);

            if ($numeric !== null && $min !== null && $max !== null && $numeric >= $min && $numeric <= $max) {
                return $value;
            }
        }

        return null;
    }
}
