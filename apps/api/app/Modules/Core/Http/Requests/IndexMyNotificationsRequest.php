<?php

namespace App\Modules\Core\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Support\Api\Rules\QueryBoolean;
use App\Support\Api\ValidationErrorBag;

/**
 * `REQ-COM` `api.md §1.1` y `§2`, `GET /me/notifications`: un filtro
 * desconocido o mal formado es `422`.
 */
class IndexMyNotificationsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'unread' => ['sometimes', new QueryBoolean],
            'cursor' => ['sometimes', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ];
    }

    protected function passedValidation(): void
    {
        $errors = new ValidationErrorBag;

        foreach (array_diff(array_keys($this->query()), array_keys($this->rules())) as $unknown) {
            $errors->add((string) $unknown, 'core.validation.filter_unknown', 'core.validation.filter_unknown');
        }

        $errors->throwIfAny();
    }
}
