<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;

/** REQ-CALIF/competencias-1.16-c.md §7, `PATCH /competency-catalogs/{public_id}`: solo `grading_scale`; `null` la quita. */
class UpdateCompetencyCatalogRequest extends CalifWriteRequest
{
    /**
     * @return array{grading_scale?: ?string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, array_fill_keys(['academic_year', 'education_level'], 'calif.validation.parent_immutable'), $errors);
        $input = [];

        if (array_key_exists('grading_scale', $body)) {
            $input['grading_scale'] = $body['grading_scale'] === null ? null : CalifInput::reference($body['grading_scale'], 'grading_scale', $errors);
        }

        $errors->throwIfAny();

        return $input;
    }
}
