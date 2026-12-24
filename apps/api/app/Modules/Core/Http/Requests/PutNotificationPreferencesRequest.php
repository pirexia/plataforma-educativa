<?php

namespace App\Modules\Core\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Core\Domain\NotificationCategory;
use Illuminate\Validation\Rule;

/**
 * `PUT /me/notification-preferences`: solo forma. El canal y si la categoría se
 * puede cambiar son reglas de negocio con código propio (`INV-010`).
 */
class PutNotificationPreferencesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'preferences' => ['present', 'array', 'list', 'max:50'],
            'preferences.*' => ['array'],
            'preferences.*.category' => ['required', 'string', Rule::enum(NotificationCategory::class)],
            'preferences.*.channel' => ['required', 'string'],
            'preferences.*.enabled' => ['required', 'boolean:strict'],
        ];
    }
}
