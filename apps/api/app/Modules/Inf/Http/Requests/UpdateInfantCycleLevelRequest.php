<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.1, `PATCH /infant-cycle-levels/{public_id}`. `development_scale` es de `1.18-c`. */
class UpdateInfantCycleLevelRequest extends InfWriteRequest
{
    /** La nueva fecha de corte, o `null` si no viene. */
    public function payload(): ?string
    {
        $body = $this->body();

        if (! array_key_exists('age_cutoff_date', $body)) {
            return null;
        }

        $errors = new ValidationErrorBag;
        $date = $this->cutoffDate($body['age_cutoff_date'], $errors);
        $errors->throwIfAny();

        return $date;
    }
}
