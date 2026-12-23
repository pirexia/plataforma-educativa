<?php

namespace App\Modules\Core\Application;

use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\NotificationCategory;
use App\Support\Api\ValidationErrorBag;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), `RN-COM-05`, `-09`, `OPEN-COM-35`: valores por defecto
 * del centro, nombre visible del remitente y dirección de respuesta.
 */
final class CentreNotificationSettings
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return array{sender_name: string|null, reply_to: string|null, default_sender_name: string,
     *     defaults: list<array{category: string, channel: string, enabled: bool, source: string}>}
     */
    public function read(): array
    {
        $settings = TenantSetting::query()->first();
        $centre = NotificationPreferenceMatrix::index(NotificationTenantDefault::query()->get());
        $defaults = [];

        foreach (NotificationCategory::cases() as $category) {
            if (! $category->isOptional()) {
                continue;
            }

            foreach (NotificationPreferenceMatrix::CHANNELS as $channel) {
                $value = NotificationPreferenceMatrix::resolve($category, $channel, [], $centre);
                $defaults[] = ['category' => $category->value, 'channel' => $channel->value, ...$value];
            }
        }

        return [
            'sender_name' => $settings?->notification_sender_name,
            'reply_to' => $settings?->notification_reply_to,
            'default_sender_name' => (string) Tenant::query()->findOrFail($this->tenant->tenantId())->name,
            'defaults' => $defaults,
        ];
    }

    /**
     * `ADR-038 §9.2`: clave ausente no se toca, `null` vacía; `defaults`, si
     * viene, sustituye al conjunto entero.
     *
     * @param  array<array-key, mixed>  $changes
     */
    public function update(array $changes): void
    {
        $errors = new ValidationErrorBag;
        $columns = [];

        if (array_key_exists('sender_name', $changes)) {
            $name = $changes['sender_name'];

            // Sobre el valor tal como llega: recortarlo antes escondería un salto de línea final.
            if ($name !== null && (! is_string($name) || ! SenderName::isSafe($name))) {
                $errors->add('sender_name', 'core.notification.sender_name_invalid', 'core.notification.sender_name_invalid');
            } else {
                $columns['notification_sender_name'] = $name === null ? null : trim($name);
            }
        }

        if (array_key_exists('reply_to', $changes)) {
            $address = $changes['reply_to'];

            if ($address !== null && (! is_string($address) || ! ReplyToAddress::isSafe($address))) {
                $errors->add('reply_to', 'core.notification.reply_to_invalid', 'core.notification.reply_to_invalid');
            } else {
                $columns['notification_reply_to'] = $address;
            }
        }

        /** @var list<array{category: string, channel: string, enabled: bool}>|null $defaults */
        $defaults = $changes['defaults'] ?? null;
        $wanted = $defaults === null ? null : NotificationPreferenceMatrix::validate($defaults, 'defaults', $errors);
        $errors->throwIfAny();

        DB::transaction(function () use ($columns, $wanted): void {
            $settings = TenantSetting::query()->lockForUpdate()->firstOrFail();

            if ($columns !== []) {
                $settings->fill($columns)->save();
            }

            if ($wanted !== null) {
                NotificationPreferenceMatrix::replace(
                    NotificationTenantDefault::query()->orderBy('id')->get(),
                    $wanted,
                    static fn (array $item): NotificationTenantDefault => NotificationTenantDefault::query()->create($item),
                );
            }
        });
    }
}
