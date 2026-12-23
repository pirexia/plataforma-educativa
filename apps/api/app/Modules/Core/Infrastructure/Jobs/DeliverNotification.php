<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Models\User;
use App\Modules\Core\Application\NotificationTextComposer;
use App\Modules\Core\Application\ReplyToAddress;
use App\Modules\Core\Application\SenderName;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationFailureReason;
use App\Modules\Core\Domain\NotificationPriority;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Infrastructure\Mail\NotificationMail;
use App\Modules\Core\Infrastructure\NotificationCircuitBreaker;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * REQ-CORE-007, `REQ-COM` `operacion.md §4`: un trabajo por entrega y canal, en
 * la cola de su prioridad (`RN-COM-10`). Lleva `tenantId` e idioma y ningún
 * secreto ni dato personal (`CA-COM-011`). Idempotente: solo envía una entrega
 * `pendiente` (`RN-COM-11`).
 *
 * `timeout` por debajo del `retry_after` más corto de la conexión (90 s). Los
 * intentos que cuentan son los de `notification_deliveries.attempts`, no los de
 * la cola: así el cortacircuitos puede reencolar sin gastarlos (`RN-COM-12`).
 */
class DeliverNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const MAX_ATTEMPTS = 3;

    public int $tries = self::MAX_ATTEMPTS;

    public int $timeout = 60;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $deliveryId,
        public readonly string $recipientLocale,
        public readonly NotificationPriority $priority,
    ) {
        $this->onQueue($priority->queue());
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return $this->priority === NotificationPriority::Urgente ? [10, 30] : [60, 300];
    }

    public function handle(TenantContext $context): void
    {
        $context->runFor($this->tenantId, function (): void {
            $this->deliver();
        });
    }

    /** Agotados los intentos de la cola o muerto el proceso: estado terminal visible. */
    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->runFor($this->tenantId, function (): void {
            $delivery = NotificationDelivery::query()->find($this->deliveryId);

            if ($delivery?->status === NotificationDeliveryStatus::Pendiente) {
                $this->markFailed($delivery, NotificationFailureReason::tryFrom((string) $delivery->failure_reason) ?? NotificationFailureReason::ErrorInterno);
            }
        });
    }

    private function deliver(): void
    {
        $delivery = NotificationDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== NotificationDeliveryStatus::Pendiente) {
            return;
        }

        // `RN-COM-15`: un centro eliminado o suspendido no envía.
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null || in_array($tenant->status, [TenantStatus::Suspendido, TenantStatus::Eliminado], true)) {
            $this->skip($delivery, NotificationSkipReason::CentroInactivo);

            return;
        }

        $notification = Notification::query()->find($delivery->notification_id);

        if ($notification === null) {
            return;
        }

        // `RN-COM-14`: un aviso caducado ya no existe para el usuario; no se envía.
        if ($notification->expires_at !== null && $notification->expires_at->lessThanOrEqualTo(now())) {
            $this->skip($delivery, NotificationSkipReason::Caducado);

            return;
        }

        if (app(UserDirectory::class)->activeIdsAmong([(int) $notification->recipient_user_id]) === []) {
            $this->skip($delivery, NotificationSkipReason::UsuarioInactivo);

            return;
        }

        if ($delivery->simulated) {
            $delivery->update(['status' => NotificationDeliveryStatus::Enviado, 'sent_at' => now()]);

            return;
        }

        $breaker = app(NotificationCircuitBreaker::class);

        if ($breaker->isOpen($delivery->channel, $this->tenantId)) {
            // Con el driver `sync` no hay retraso posible: reencolar sería recursión infinita.
            if (! $this->job instanceof SyncJob) {
                self::dispatch($this->tenantId, $this->deliveryId, $this->recipientLocale, $this->priority)
                    ->delay($breaker->openSeconds());
            }

            return;
        }

        $delivery->update(['attempts' => $delivery->attempts + 1]);

        try {
            $messageId = $this->send($tenant, $notification, $delivery);
        } catch (Throwable $e) {
            $this->handleFailure($delivery, $e, $breaker);

            return;
        }

        $breaker->recordSuccess($delivery->channel, $this->tenantId);
        $delivery->update([
            'status' => NotificationDeliveryStatus::Enviado,
            'sent_at' => now(),
            'failure_reason' => null,
            'provider_message_id' => $messageId,
        ]);
    }

    private function send(Tenant $tenant, Notification $notification, NotificationDelivery $delivery): ?string
    {
        if ($delivery->channel !== NotificationChannel::Email) {
            throw new RuntimeException('Canal sin adaptador.');
        }

        $type = app(NotificationTypeCatalog::class)->get($notification->type_code);
        $user = User::query()->with('person')->findOrFail($notification->recipient_user_id);
        $composer = app(NotificationTextComposer::class);
        /** @var array<string, string|int> $params */
        $params = $notification->params;

        // `RN-COM-09`: se revalidan al enviar; un valor no admisible no llega a las cabeceras.
        $settings = TenantSetting::query()->first();
        $senderName = Arr::first(
            [$settings?->notification_sender_name, $tenant->name],
            static fn (?string $name): bool => $name !== null && SenderName::isSafe($name),
        ) ?? (string) config('mail.from.name');
        $replyTo = $settings?->notification_reply_to;

        $sent = Mail::to($user->email)
            ->locale(NotificationTextComposer::languageFor($this->recipientLocale))
            ->send(new NotificationMail(
                senderName: $senderName,
                givenName: (string) ($user->person->given_name ?? ''),
                subjectLine: $composer->subject($type, $params, $this->recipientLocale),
                title: $composer->title($type, $params, $this->recipientLocale),
                body: $composer->body($type, $params, $this->recipientLocale),
                url: $notification->link === null ? null : "https://{$tenant->slug}.".config('tenancy.base_domain').$notification->link,
                opaqueRef: $delivery->opaque_ref,
                replyToAddress: $replyTo !== null && ReplyToAddress::isSafe($replyTo) ? $replyTo : null,
            ));

        return $sent?->getMessageId();
    }

    /**
     * La excepción que sale de aquí solo lleva el motivo normalizado: la del
     * transporte puede contener la dirección y acabaría en `failed_jobs` y en
     * los registros (`ADR-079 §4.11.7`).
     */
    private function handleFailure(NotificationDelivery $delivery, Throwable $e, NotificationCircuitBreaker $breaker): void
    {
        $code = (int) $e->getCode();
        $reason = match (true) {
            ! $e instanceof TransportExceptionInterface => NotificationFailureReason::ErrorInterno,
            $code >= 500 => NotificationFailureReason::RechazoPermanente,
            $code >= 400 && $code !== 421 => NotificationFailureReason::RechazoTemporal,
            default => NotificationFailureReason::ProveedorNoDisponible,
        };

        if ($reason === NotificationFailureReason::ProveedorNoDisponible) {
            $breaker->recordFailure($delivery->channel, $this->tenantId);
        }

        $sanitized = new RuntimeException("Entrega {$delivery->public_id} fallida: {$reason->value} (".$e::class.').');

        if ($delivery->attempts >= self::MAX_ATTEMPTS) {
            $this->markFailed($delivery, $reason);
            $this->fail($sanitized);

            return;
        }

        $delivery->update(['failure_reason' => $reason->value]);

        throw $sanitized;
    }

    private function markFailed(NotificationDelivery $delivery, NotificationFailureReason $reason): void
    {
        $delivery->update(['status' => NotificationDeliveryStatus::Fallido, 'failure_reason' => $reason->value, 'failed_at' => now()]);
    }

    private function skip(NotificationDelivery $delivery, NotificationSkipReason $reason): void
    {
        $delivery->update(['status' => NotificationDeliveryStatus::Omitido, 'skip_reason' => $reason]);
    }
}
