<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.2, `POST /infant-groups`. */
class StoreInfantGroupRequest extends InfWriteRequest
{
    /**
     * @return array{group: string, age_band: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $input = [
            'group' => $this->reference($body['group'] ?? null, 'group', $errors),
            'age_band' => $this->ageBand($body['age_band'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $input;
    }
}
