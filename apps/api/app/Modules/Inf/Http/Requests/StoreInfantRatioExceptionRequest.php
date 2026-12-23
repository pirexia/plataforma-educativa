<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.5, `POST /infant-ratio-exceptions` (`RN-INF-07`). */
class StoreInfantRatioExceptionRequest extends InfWriteRequest
{
    /**
     * @return array{group: string, justification: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $input = [
            'group' => $this->reference($body['group'] ?? null, 'group', $errors),
            'justification' => $this->justification($body['justification'] ?? null, 'justification', $errors),
        ];
        $errors->throwIfAny();

        return $input;
    }
}
