<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.2, `PATCH /infant-groups/{public_id}`. */
class UpdateInfantGroupRequest extends InfWriteRequest
{
    public function payload(): string
    {
        $errors = new ValidationErrorBag;
        $band = $this->ageBand($this->body()['age_band'] ?? null, $errors);
        $errors->throwIfAny();

        return $band;
    }
}
