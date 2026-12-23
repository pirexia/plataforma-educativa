<?php

namespace App\Modules\Core\Infrastructure;

use App\Models\User;
use App\Modules\Core\Domain\InvalidNotificationException;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationBatchResult;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryState;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationFailureReason;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\NotificationTypeDescriptor;
use App\Modules\Core\Domain\Notifier;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Infrastructure\Jobs\DeliverNotification;
use App\Support\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * REQ-CORE-007 (1.19a-1): el motor. Crea el aviso en la aplicación, decide las
 * entregas por canal con los valores por defecto del producto (`RN-COM-05`; las
 * preferencias llegan en `1.19a-2`) y encola un trabajo por entrega pendiente.
 * No audita: la traza es su propio registro (`funcional.md §12.8`).
 */
final class DatabaseNotifier implements Notifier
{
    public function __construct(
        private readonly NotificationTypeCatalog $types,
        private readonly UserDirectory $users,
        private readonly TenantSettingsReader $settings,
        private readonly TenantContext $tenant,
    ) {}

    public function notify(
        string $typeCode,
        array $recipientUserIds,
        array $params = [],
        ?string $link = null,
        ?string $originKey = null,
        ?string $idempotencyKey = null,
        ?DateTimeInterface $expiresAt = null,
        bool $simulate = false,
    ): NotificationBatchResult {
        $type = $this->types->get($typeCode);
        $tenantId = $this->tenant->tenantId();

        $this->assertParams($type, $params);
        $this->assertLink($type, $link);

        if ($idempotencyKey !== null && ($idempotencyKey === '' || mb_strlen($idempotencyKey) > 128)) {
            throw new InvalidNotificationException("Aviso «{$typeCode}»: la clave de idempotencia debe tener entre 1 y 128 caracteres.");
        }

        $requested = array_values(array_unique($recipientUserIds));
        $active = $this->users->activeIdsAmong($requested);
        $discarded = array_fill_keys(array_values(array_diff($requested, $active)), NotificationSkipReason::UsuarioInactivo);

        $attributes = [
            'type_code' => $type->code,
            'category' => $type->category,
            'priority' => $type->priority,
            // `notifications_params_check` exige un objeto JSON: sin parámetros es `{}`, no `[]`.
            'params' => (object) $params,
            'link' => $link,
            'origin_key' => $originKey,
            'idempotency_key' => $idempotencyKey,
            'expires_at' => $expiresAt,
        ];

        $ids = DB::transaction(function () use ($type, $tenantId, $active, $attributes, $idempotencyKey, $simulate): array {
            $defaultLocale = $this->settings->defaultLocale();
            $ids = [];

            foreach (User::query()->with('person')->whereIn('id', $active)->orderBy('id')->get() as $user) {
                $userId = (int) $user->id;

                if ($idempotencyKey !== null && ($existing = $this->existing($type->code, $userId, $idempotencyKey)) !== null) {
                    $ids[$userId] = $existing;

                    continue;
                }

                try {
                    // Punto de retorno propio: una emisión concurrente con la misma clave no aborta la transacción.
                    $ids[$userId] = DB::transaction(fn (): string => $this->create(
                        $type, $tenantId, $user, $user->person->locale ?? $defaultLocale, $attributes, $simulate,
                    ));
                } catch (UniqueConstraintViolationException $e) {
                    $existing = $idempotencyKey === null ? null : $this->existing($type->code, $userId, $idempotencyKey);
                    $ids[$userId] = $existing ?? throw $e;
                }
            }

            return $ids;
        });

        return new NotificationBatchResult($ids, $discarded);
    }

    public function deliveryStatesByOrigin(string $moduleCode, string $originKey): array
    {
        return $this->states($moduleCode, fn (Builder $query) => $query->where('origin_key', $originKey));
    }

    public function deliveryStatesFor(string $moduleCode, array $notificationPublicIds): array
    {
        return $this->states($moduleCode, fn (Builder $query) => $query->whereIn('public_id', $notificationPublicIds));
    }

    /**
     * @param  callable(Builder<Notification>): mixed  $filter
     * @return list<NotificationDeliveryState>
     */
    private function states(string $moduleCode, callable $filter): array
    {
        $codes = [];

        foreach ($this->types->all() as $type) {
            if (str_starts_with($type->code, $moduleCode.'.')) {
                $codes[] = $type->code;
            }
        }

        $query = Notification::query()->with('deliveries')->whereIn('type_code', $codes);
        $filter($query);

        $states = [];

        foreach ($query->orderBy('id')->get() as $notification) {
            foreach ($notification->deliveries->sortBy('id') as $delivery) {
                $states[] = new NotificationDeliveryState(
                    $notification->public_id,
                    $delivery->channel,
                    $delivery->status,
                    $delivery->skip_reason,
                    $delivery->failure_reason === null ? null : NotificationFailureReason::tryFrom($delivery->failure_reason),
                );
            }
        }

        return $states;
    }

    private function existing(string $typeCode, int $userId, string $idempotencyKey): ?string
    {
        return Notification::query()
            ->where('recipient_user_id', $userId)
            ->where('type_code', $typeCode)
            ->where('idempotency_key', $idempotencyKey)
            ->first()?->public_id;
    }

    /** @param array<string, mixed> $attributes */
    private function create(
        NotificationTypeDescriptor $type,
        int $tenantId,
        User $user,
        string $locale,
        array $attributes,
        bool $simulate,
    ): string {
        // `RN-COM-03`: el aviso en la aplicación se crea siempre.
        $notification = Notification::create([...$attributes, 'recipient_user_id' => $user->id]);

        foreach ($type->channels as $channel) {
            $skip = $this->skipReason($type, $channel, (string) $user->email);

            // `RN-COM-11`: la fila, con su clave única, existe antes de encolar.
            $delivery = NotificationDelivery::create([
                'notification_id' => $notification->id,
                'channel' => $channel,
                'status' => $skip === null ? NotificationDeliveryStatus::Pendiente : NotificationDeliveryStatus::Omitido,
                'skip_reason' => $skip,
                'destination_hint' => $channel === NotificationChannel::Email ? self::maskEmail((string) $user->email) : null,
                'opaque_ref' => Str::random(40),
                'simulated' => $simulate,
                'queued_at' => $skip === null ? now() : null,
            ]);

            if ($skip === null) {
                DeliverNotification::dispatch($tenantId, (int) $delivery->id, $locale, $type->priority);
            }
        }

        return $notification->public_id;
    }

    /**
     * `RN-COM-05`, `RN-COM-06`: valores por defecto del producto
     * (`ADR-079 §4.7`); solo la informativa o comercial está desactivada. No hay
     * suscripciones *push* hasta `1.19e`.
     */
    private function skipReason(NotificationTypeDescriptor $type, NotificationChannel $channel, string $email): ?NotificationSkipReason
    {
        if ($type->category === NotificationCategory::InformativaComercial) {
            return NotificationSkipReason::CategoriaNoPermitida;
        }

        if ($channel !== NotificationChannel::Email) {
            return NotificationSkipReason::SinSuscripcion;
        }

        return trim($email) === '' ? NotificationSkipReason::SinDireccion : null;
    }

    /** `ADR-079 §4.9.3`: indicio para soporte, nunca la dirección (`a***@e***.com`). */
    private static function maskEmail(string $email): ?string
    {
        if (! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);
        $dot = strrpos($domain, '.');
        $suffix = $dot === false ? '' : substr($domain, $dot);

        return mb_substr(mb_substr($local, 0, 1).'***@'.mb_substr($domain, 0, 1).'***'.$suffix, 0, 64);
    }

    /** @param array<array-key, mixed> $params */
    private function assertParams(NotificationTypeDescriptor $type, array $params): void
    {
        $declared = array_map(static fn ($param): string => $param->name, $type->params);
        $given = array_keys($params);

        if (array_diff($declared, $given) !== [] || array_diff($given, $declared) !== []) {
            throw new InvalidNotificationException("Aviso «{$type->code}»: los parámetros deben ser exactamente los declarados.");
        }

        foreach ($params as $name => $value) {
            if (! is_int($value) && (! is_string($value) || preg_match('/^[^\p{Cc}\p{Zl}\p{Zp}]*$/u', $value) !== 1)) {
                throw new InvalidNotificationException("Aviso «{$type->code}»: el parámetro «{$name}» debe ser un entero o un texto sin caracteres de control.");
            }
        }
    }

    /** Ruta relativa de la SPA: sin `//`, sin barra invertida y sin caracteres de control. */
    private function assertLink(NotificationTypeDescriptor $type, ?string $link): void
    {
        if ($link === null) {
            return;
        }

        if (! $type->hasLink
            || ! str_starts_with($link, '/')
            || str_starts_with($link, '//')
            || preg_match('/^[^\\\\\p{C}\p{Z}]*$/u', $link) !== 1) {
            throw new InvalidNotificationException("Aviso «{$type->code}»: enlace no válido.");
        }
    }
}
