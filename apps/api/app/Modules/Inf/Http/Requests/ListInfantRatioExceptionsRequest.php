<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Application\InfErrors;
use App\Modules\Inf\Domain\ExceptionState;

/** REQ-INF/api.md §1.5, listado: `academic_year` obligatorio; `group` y `state` opcionales; paginado por página. */
class ListInfantRatioExceptionsRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'group' => ['sometimes', 'string', 'ulid'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function group(): ?string
    {
        $value = $this->query('group');

        return is_string($value) ? $value : null;
    }

    public function state(): ?ExceptionState
    {
        $value = $this->query('state');

        if ($value === null) {
            return null;
        }

        return (is_string($value) ? ExceptionState::tryFrom($value) : null)
            ?? throw InfErrors::invalid('state', 'inf.validation.state_invalid');
    }
}
