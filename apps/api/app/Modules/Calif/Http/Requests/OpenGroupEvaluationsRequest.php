<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Http\Requests\Rules\PlainText;

/**
 * REQ-CALIF/api.md §2, `POST /evaluation-periods/{public_id}/group-evaluations`: `groups` (lista de `public_id`) **o**
 * `all: true`, exactamente uno.
 */
class OpenGroupEvaluationsRequest extends CalifWriteRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'all' => ['sometimes', 'boolean', 'accepted', 'prohibits:groups'],
            'groups' => ['required_without:all', 'array', 'min:1', 'max:500'],
            'groups.*' => ['required', 'string', 'max:64', new PlainText],
        ];
    }

    /** @return list<string>|null `null` = todos los de la etapa */
    public function groups(): ?array
    {
        if ($this->boolean('all')) {
            return null;
        }

        return array_values(array_map('strval', (array) $this->input('groups')));
    }
}
