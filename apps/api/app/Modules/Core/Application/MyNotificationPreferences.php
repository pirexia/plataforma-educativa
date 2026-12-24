<?php

namespace App\Modules\Core\Application;

use App\Models\User;
use App\Modules\Core\Domain\Models\NotificationPreference;
use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\NotificationCategory;
use App\Support\Api\ValidationErrorBag;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `api.md §1.1`: preferencias propias, siempre
 * del usuario de la sesión (`permisos.md §1`, autoservicio por identidad).
 */
final class MyNotificationPreferences
{
    /** @return list<array{category: string, channel: string, enabled: bool, optional: bool, source: string}> */
    public function matrix(User $user): array
    {
        $own = NotificationPreferenceMatrix::index(NotificationPreference::query()->where('user_id', $user->id)->get());
        $centre = NotificationPreferenceMatrix::index(NotificationTenantDefault::query()->get());
        $matrix = [];

        foreach (NotificationCategory::cases() as $category) {
            foreach (NotificationPreferenceMatrix::CHANNELS as $channel) {
                $value = NotificationPreferenceMatrix::resolve($category, $channel, $own, $centre);
                $matrix[] = [
                    'category' => $category->value,
                    'channel' => $channel->value,
                    'enabled' => $value['enabled'],
                    'optional' => $category->isOptional(),
                    'source' => $value['source'],
                ];
            }
        }

        return $matrix;
    }

    /** @param list<array{category: string, channel: string, enabled: bool}> $preferences */
    public function replace(User $user, array $preferences): void
    {
        $errors = new ValidationErrorBag;
        $wanted = NotificationPreferenceMatrix::validate($preferences, 'preferences', $errors);
        $errors->throwIfAny();

        DB::transaction(function () use ($user, $wanted): void {
            // Serializa dos escrituras del mismo usuario: sin esto, el índice único daría un 500 a la segunda.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            NotificationPreferenceMatrix::replace(
                NotificationPreference::query()->where('user_id', $user->id)->orderBy('id')->get(),
                $wanted,
                static fn (array $item): NotificationPreference => NotificationPreference::query()->create(['user_id' => $user->id, ...$item]),
            );
        });
    }
}
