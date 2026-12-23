<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.7, `POST /infant-cycle-authorizations` (`RN-INF-10`). */
class StoreInfantCycleAuthorizationRequest extends InfWriteRequest
{
    /**
     * @return array{reference: string, issuing_body: string, valid_from: string, valid_until: ?string, notes: ?string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $until = $body['valid_until'] ?? null;
        $input = [
            'reference' => $this->requiredText($body['reference'] ?? null, 'reference', $errors),
            'issuing_body' => $this->requiredText($body['issuing_body'] ?? null, 'issuing_body', $errors),
            'valid_from' => $this->civilDate($body['valid_from'] ?? null, 'valid_from', 'inf.validation.valid_from_required', $errors),
            'valid_until' => $until === null ? null : $this->civilDate($until, 'valid_until', 'inf.validation.valid_until_invalid', $errors),
            'notes' => $this->optionalText($body['notes'] ?? null, 'notes', (int) config('inf.text.notes_max'), $errors),
        ];
        $errors->throwIfAny();

        return $input;
    }
}
