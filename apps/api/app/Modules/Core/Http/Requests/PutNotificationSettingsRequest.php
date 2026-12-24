<?php

namespace App\Modules\Core\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Core\Domain\NotificationCategory;
use Illuminate\Validation\Rule;

/**
 * `PUT /notification-settings`: solo forma de `defaults`. `sender_name` y
 * `reply_to` los valida el servicio, con sus códigos propios (`api.md §1.1`).
 */
class PutNotificationSettingsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'sender_name' => ['sometimes'],
            'reply_to' => ['sometimes'],
            'defaults' => ['sometimes', 'present', 'array', 'list', 'max:50'],
            'defaults.*' => ['array'],
            'defaults.*.category' => ['required', 'string', Rule::enum(NotificationCategory::class)],
            'defaults.*.channel' => ['required', 'string'],
            'defaults.*.enabled' => ['required', 'boolean:strict'],
        ];
    }
}
