<?php

namespace App\Modules\Inf\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Inf\Application\InfErrors;
use App\Modules\Inf\Domain\AuthorizationState;

/** REQ-INF/api.md §1.7, `GET /infant-cycle-authorizations`: filtro `state` opcional. */
class ListInfantCycleAuthorizationsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    public function state(): ?AuthorizationState
    {
        $value = $this->query('state');

        if ($value === null) {
            return null;
        }

        return (is_string($value) ? AuthorizationState::tryFrom($value) : null)
            ?? throw InfErrors::invalid('state', 'inf.validation.state_invalid');
    }
}
