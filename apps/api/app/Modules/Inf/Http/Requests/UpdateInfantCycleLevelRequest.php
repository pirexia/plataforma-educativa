<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.1, `PATCH /infant-cycle-levels/{public_id}`. `development_scale` (1.18-c): `public_id` o `null`. */
class UpdateInfantCycleLevelRequest extends InfWriteRequest
{
    /** @return array{cutoff?: string, development_scale?: ?string} solo las claves presentes */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $changes = [];

        if (array_key_exists('age_cutoff_date', $body)) {
            $changes['cutoff'] = $this->cutoffDate($body['age_cutoff_date'], $errors);
        }

        if (array_key_exists('development_scale', $body)) {
            $value = $body['development_scale'];

            if ($value !== null && (! is_string($value) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $value) !== 1)) {
                $errors->add('development_scale', 'inf.validation.scale_not_found', 'inf.validation.scale_not_found');
            } else {
                $changes['development_scale'] = $value;
            }
        }

        $errors->throwIfAny();

        return $changes;
    }
}
