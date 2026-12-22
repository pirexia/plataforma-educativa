<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;

/**
 * REQ-CALIF/api.md §2, `PATCH /evaluation-periods/{public_id}`: solo `name_translations` y `position`; `kind`, etapa,
 * período lectivo y curso académico son inmutables (`RN-CALIF-02`, `-10`).
 */
class UpdateEvaluationPeriodRequest extends CalifWriteRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['position' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000']];
    }

    /**
     * @return array{name_translations?: mixed, position?: int}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, array_fill_keys(['academic_year', 'education_level', 'academic_period', 'kind'], 'calif.validation.parent_immutable'), $errors);
        $errors->throwIfAny();

        $input = [];

        if (array_key_exists('position', $body)) {
            $input['position'] = (int) $body['position'];
        }

        if (array_key_exists('name_translations', $body)) {
            $input['name_translations'] = $body['name_translations'];
        }

        return $input;
    }
}
