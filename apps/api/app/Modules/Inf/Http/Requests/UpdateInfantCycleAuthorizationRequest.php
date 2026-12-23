<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.7, `PATCH /infant-cycle-authorizations/{public_id}`: solo los campos que vienen. */
class UpdateInfantCycleAuthorizationRequest extends InfWriteRequest
{
    /**
     * @return array<string, string|null>
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $changes = [];

        foreach (['reference', 'issuing_body'] as $field) {
            if (array_key_exists($field, $body)) {
                $changes[$field] = $this->requiredText($body[$field], $field, $errors);
            }
        }

        if (array_key_exists('valid_from', $body)) {
            $changes['valid_from'] = $this->civilDate($body['valid_from'], 'valid_from', 'inf.validation.valid_from_required', $errors);
        }

        if (array_key_exists('valid_until', $body)) {
            $changes['valid_until'] = $body['valid_until'] === null ? null : $this->civilDate($body['valid_until'], 'valid_until', 'inf.validation.valid_until_invalid', $errors);
        }

        if (array_key_exists('notes', $body)) {
            $changes['notes'] = $this->optionalText($body['notes'], 'notes', (int) config('inf.text.notes_max'), $errors);
        }

        $errors->throwIfAny();

        return $changes;
    }
}
