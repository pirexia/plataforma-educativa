<?php

namespace App\Modules\Core\Infrastructure;

use App\Models\User;
use App\Modules\Core\Application\NotificationPreferenceMatrix;
use App\Modules\Core\Domain\InvalidNotificationException;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\Models\NotificationPreference;
use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\NotificationBatchResult;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryState;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationFailureReason;
use App\Modules\Core\Domain\NotificationPriority;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\NotificationTypeDescriptor;
use App\Modules\Core\Domain\Notifier;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Infrastructure\Jobs\DeliverNotification;
use App\Support\Audit\AuditActor;
use App\Support\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * REQ-CORE-007 (1.19a-1, 1.19a-2): el motor. Crea el aviso en la aplicación,
 * decide las entregas por canal con la preferencia del usuario, el valor del
 * centro o el del producto (`RN-COM-05`), aplica los topes del envío masivo
 * (`RN-COM-13`) y encola un trabajo por entrega pendiente.
 * No audita: la traza es su propio registro (`funcional.md §12.8`).
 */
final class DatabaseNotifier implements Notifier
{
    private const INSERT_CHUNK = 500;

    public function __construct(
        private readonly NotificationTypeCatalog $types,
        private readonly UserDirectory $users,
        private readonly TenantSettingsReader $settings,
        private readonly TenantContext $tenant,
        private readonly MassiveSendQuota $quota,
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

        // `RN-COM-13`: antes de crear o encolar nada. Urgente y seguridad de la cuenta no consumen cupo.
        $limited = $type->priority === NotificationPriority::Masiva
            && ! in_array($type->category, [NotificationCategory::Urgente, NotificationCategory::SeguridadCuenta], true)
            && $active !== [];
        $consumed = false;

        if ($limited) {
            $this->quota->assertRecipients(count($active));

            // Repetir una emisión ya hecha (reintento del emisor) no es otro envío: solo si
            // todos los destinatarios activos tienen ya su aviso con esta clave (#1025, #1026).
            if ($idempotencyKey === null || Notification::query()
                ->where('type_code', $type->code)
                ->where('idempotency_key', $idempotencyKey)
                ->whereIn('recipient_user_id', $active)
                ->count() < count($active)) {
                $this->quota->consume($tenantId);
                $consumed = true;
            }
        }

        $emit = function () use ($type, $tenantId, $active, $attributes, $idempotencyKey, $simulate): array {
            $defaultLocale = $this->settings->defaultLocale();
            $ids = [];

            $users = User::query()->with('person')->whereIn('id', $active)->orderBy('id')->get();

            foreach ($users->chunk(self::INSERT_CHUNK) as $chunk) {
                $created = $this->insertNotifications($tenantId, $chunk->all(), $attributes);
                $this->insertDeliveries($type, $tenantId, $chunk->all(), $created, $defaultLocale, $simulate);

                foreach ($created as $userId => $notification) {
                    $ids[$userId] = $notification['public_id'];
                }
            }

            // Los que `ON CONFLICT` saltó: ya tenían aviso con esta clave (también si lo creó otra transacción).
            $skipped = $users->modelKeys() === [] ? [] : array_values(array_diff($users->modelKeys(), array_keys($ids)));

            if ($skipped !== []) {
                $ids += $this->existing($type->code, $skipped, (string) $idempotencyKey);
            }

            ksort($ids);

            return $ids;
        };

        try {
            $ids = DB::transaction($emit);
        } catch (Throwable $e) {
            if ($consumed) {
                $this->quota->release($tenantId);
            }

            throw $e;
        }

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

    /**
     * @param  list<int>  $userIds
     * @return array<int, string> id de usuario => `public_id` del aviso ya emitido
     */
    private function existing(string $typeCode, array $userIds, string $idempotencyKey): array
    {
        $found = Notification::query()
            ->whereIn('recipient_user_id', $userIds)
            ->where('type_code', $typeCode)
            ->where('idempotency_key', $idempotencyKey)
            ->pluck('public_id', 'recipient_user_id')
            ->all();

        if (count($found) !== count($userIds)) {
            throw new RuntimeException("Aviso «{$typeCode}»: conflicto al insertar sin aviso previo con la misma clave.");
        }

        return $found;
    }

    /**
     * `RN-COM-03`: el aviso en la aplicación se crea siempre. Por lotes, sin
     * eventos de modelo (`datos.md §4`), así que centro, `public_id`, marcas de
     * tiempo y autoría se rellenan aquí. `ON CONFLICT DO NOTHING` sobre el índice
     * parcial de idempotencia: una emisión concurrente con la misma clave no
     * aborta la transacción.
     *
     * @param  array<int, User>  $users
     * @param  array<string, mixed>  $attributes
     * @return array<int, array{id: int, public_id: string}> por id de usuario, solo los insertados
     */
    private function insertNotifications(int $tenantId, array $users, array $attributes): array
    {
        $model = new Notification;
        $shared = [
            ...$this->stamps($model, $tenantId),
            'type_code' => $attributes['type_code'],
            'category' => $attributes['category']->value,
            'priority' => $attributes['priority']->value,
            'params' => json_encode($attributes['params'], JSON_THROW_ON_ERROR),
            'link' => $attributes['link'],
            'origin_key' => $attributes['origin_key'],
            'idempotency_key' => $attributes['idempotency_key'],
            'expires_at' => $attributes['expires_at'] === null ? null : $model->fromDateTime($attributes['expires_at']),
        ];
        $rows = [];

        foreach ($users as $user) {
            $rows[] = [...$shared, 'public_id' => (string) Str::ulid(), 'recipient_user_id' => (int) $user->id];
        }

        $inserted = Notification::query()->getQuery()
            ->insertOrIgnoreReturning($rows, ['id', 'public_id', 'recipient_user_id']);
        $created = [];

        foreach ($inserted as $row) {
            $created[(int) $row->recipient_user_id] = ['id' => (int) $row->id, 'public_id' => (string) $row->public_id];
        }

        return $created;
    }

    /**
     * `RN-COM-11`: la fila, con su clave única, existe antes de encolar.
     *
     * @param  array<int, User>  $users
     * @param  array<int, array{id: int, public_id: string}>  $created
     */
    private function insertDeliveries(
        NotificationTypeDescriptor $type,
        int $tenantId,
        array $users,
        array $created,
        string $defaultLocale,
        bool $simulate,
    ): void {
        $model = new NotificationDelivery;
        $stamps = $this->stamps($model, $tenantId);
        $rows = [];
        $locales = [];
        $centre = NotificationPreferenceMatrix::index(NotificationTenantDefault::query()->where('category', $type->category)->get());
        $preferences = NotificationPreference::query()
            ->where('category', $type->category)
            ->whereIn('user_id', array_keys($created))
            ->get()
            ->groupBy('user_id');

        foreach ($users as $user) {
            $notification = $created[(int) $user->id] ?? null;

            if ($notification === null) {
                continue;
            }

            $locales[$notification['id']] = $user->person->locale ?? $defaultLocale;

            $own = NotificationPreferenceMatrix::index($preferences->get($user->id) ?? new Collection);

            foreach ($type->channels as $channel) {
                $skip = $this->skipReason($type, $channel, (string) $user->email, $own, $centre);

                $rows[] = [
                    ...$stamps,
                    'public_id' => (string) Str::ulid(),
                    'notification_id' => $notification['id'],
                    'channel' => $channel->value,
                    'status' => ($skip === null ? NotificationDeliveryStatus::Pendiente : NotificationDeliveryStatus::Omitido)->value,
                    'skip_reason' => $skip?->value,
                    'destination_hint' => $channel === NotificationChannel::Email ? self::maskEmail((string) $user->email) : null,
                    'opaque_ref' => Str::random(40),
                    'simulated' => $simulate,
                    'queued_at' => $skip === null ? $stamps['created_at'] : null,
                ];
            }
        }

        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            NotificationDelivery::query()->insert($chunk);
        }

        $pending = NotificationDelivery::query()
            ->whereIn('notification_id', array_keys($locales))
            ->where('status', NotificationDeliveryStatus::Pendiente)
            ->orderBy('id')
            ->get(['id', 'notification_id']);

        foreach ($pending as $delivery) {
            DeliverNotification::dispatch($tenantId, (int) $delivery->id, $locales[(int) $delivery->notification_id], $type->priority);
        }
    }

    /** @return array<string, mixed> lo que `TenantModel` rellenaría en `creating` */
    private function stamps(Notification|NotificationDelivery $model, int $tenantId): array
    {
        $now = $model->fromDateTime(now());
        $actor = AuditActor::resolveUserId();

        return [
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
            'created_by' => $actor,
            'updated_by' => $actor,
        ];
    }

    /**
     * `RN-COM-05`: canal admitido por el tipo, permitido por la categoría,
     * activo (usuario → centro → producto) y con destino utilizable. La
     * informativa o comercial no se puede activar (`ADR-079 §4.7`). No hay
     * suscripciones *push* hasta `1.19e`.
     *
     * @param  array<string, bool>  $own
     * @param  array<string, bool>  $centre
     */
    private function skipReason(NotificationTypeDescriptor $type, NotificationChannel $channel, string $email, array $own, array $centre): ?NotificationSkipReason
    {
        if (! $type->category->enabledByProduct()) {
            return NotificationSkipReason::CategoriaNoPermitida;
        }

        if (! NotificationPreferenceMatrix::resolve($type->category, $channel, $own, $centre)['enabled']) {
            return NotificationSkipReason::Preferencia;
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
            if (! is_int($value) && (! is_string($value) || preg_match('/^[^\p{Cc}\p{Zl}\p{Zp}]*$/uD', $value) !== 1)) {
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
            || preg_match('/^[^\\\\\p{C}\p{Z}]*$/uD', $link) !== 1) {
            throw new InvalidNotificationException("Aviso «{$type->code}»: enlace no válido.");
        }
    }
}
