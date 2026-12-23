<?php

namespace App\Modules\Core\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Support\Api\Rules\InList;
use App\Support\Api\ValidationErrorBag;

/**
 * `REQ-COM` `api.md §1.1` y `§2`, `GET /notification-deliveries`: un filtro
 * desconocido o mal formado es `422`.
 */
class IndexNotificationDeliveriesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', new InList(array_column(NotificationDeliveryStatus::cases(), 'value'))],
            'channel' => ['sometimes', new InList(array_column(NotificationChannel::cases(), 'value'))],
            'type' => ['sometimes', 'string', 'max:128'],
            'recipient' => ['sometimes', 'string', 'ulid'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'origin' => ['sometimes', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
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
