<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;

/** REQ-CALIF/api.md §2, `PATCH /grading-scale-assignments/{public_id}`: solo `grading_scale`. */
class UpdateGradingScaleAssignmentRequest extends CalifWriteRequest
{
    public function payload(): ?string
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, array_fill_keys(['academic_year', 'education_level', 'subject'], 'calif.validation.parent_immutable'), $errors);
        $scale = array_key_exists('grading_scale', $body) ? CalifInput::reference($body['grading_scale'], 'grading_scale', $errors) : null;

        $errors->throwIfAny();

        return $scale;
    }
}
