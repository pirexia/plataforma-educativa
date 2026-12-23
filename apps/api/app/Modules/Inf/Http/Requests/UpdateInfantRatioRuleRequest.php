<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.3, `PATCH /infant-ratio-rules/{public_id}`: solo los campos que vienen. */
class UpdateInfantRatioRuleRequest extends InfWriteRequest
{
    /**
     * @return array{max_students_per_group?: int, legal_reference?: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $changes = [];

        if (array_key_exists('max_students_per_group', $body)) {
            $changes['max_students_per_group'] = $this->maximum($body['max_students_per_group'], $errors);
        }

        if (array_key_exists('legal_reference', $body)) {
            $changes['legal_reference'] = $this->legalReference($body['legal_reference'], $errors);
        }

        $errors->throwIfAny();

        return $changes;
    }
}
