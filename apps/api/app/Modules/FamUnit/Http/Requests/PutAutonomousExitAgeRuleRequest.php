<?php

namespace App\Modules\FamUnit\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-PRL/api.md §8.9.2, `PUT /autonomous-exit-age-rules`: `stage` (código de etapa) y `min_age_years`, entero JSON entre 1 y 18.
 */
class PutAutonomousExitAgeRuleRequest extends FamUnitRequest
{
    public const MIN = 1;

    public const MAX = 18;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /** El código de etapa; si no es admisible lo rechaza el servicio. */
    public function stage(): string
    {
        $value = $this->body()['stage'] ?? null;

        if (! is_string($value) || $value === '') {
            $errors = new ValidationErrorBag;
            $errors->add('stage', 'fam_unit.validation.required', 'fam_unit.validation.required');
            $errors->throwIfAny();
        }

        return (string) $value;
    }

    public function minAgeYears(): int
    {
        $value = $this->body()['min_age_years'] ?? null;
        $errors = new ValidationErrorBag;

        if ($value === null) {
            $errors->add('min_age_years', 'fam_unit.validation.required', 'fam_unit.validation.required');
        } elseif (! is_int($value) || $value < self::MIN || $value > self::MAX) {
            $errors->add('min_age_years', 'fam_unit.validation.integer_out_of_range', 'fam_unit.validation.integer_out_of_range', ['min' => self::MIN, 'max' => self::MAX]);
        }

        $errors->throwIfAny();

        return (int) $value;
    }
}
