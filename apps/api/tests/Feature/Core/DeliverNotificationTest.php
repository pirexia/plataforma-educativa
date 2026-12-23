<?php

use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationFailureReason;
use App\Modules\Core\Domain\NotificationPriority;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Modules\Core\Domain\Notifier;
use App\Modules\Core\Infrastructure\Jobs\DeliverNotification;
use App\Modules\Core\Infrastructure\NotificationCircuitBreaker;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * REQ-CORE-007 (1.19a-1): trabajo de entrega (`REQ-COM` `operacion.md §4`,
 * `funcional.md §5`, `RN-COM-11`, `-12`, `-15`, `CA-COM-011`, `CA-COM-016`).
 */
beforeEach(function (): void {
    Queue::fake();
    app(NotificationCircuitBreaker::class)->recordSuccess(NotificationChannel::Email, 0);
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Emite y devuelve el único trabajo encolado. */
function notifJob(Tenant $tenant, int $userId, string $type = 'prueba.aviso'): DeliverNotification
{
    notifSend($tenant, [$userId], $type);
    app(NotificationCircuitBreaker::class)->recordSuccess(NotificationChannel::Email, $tenant->id);

    return Queue::pushed(DeliverNotification::class)->last();
}

function runNotifJob(DeliverNotification $job): ?Throwable
{
    try {
        $job->handle(app(TenantContext::class));
    } catch (Throwable $e) {
        return $e;
    }

    return null;
}

function theDelivery(Tenant $tenant): NotificationDelivery
{
    return notifInTenant($tenant, fn () => NotificationDelivery::query()->where('channel', 'email')->sole());
}

/** @return list<mixed> correos de avisos (no las invitaciones del alta del centro) */
function sentMessages(): array
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn ($m) => $m->getOriginalMessage()->getHeaders()->has('X-Notification-Ref'))->values()->all();
}

function failingMail(int $code): void
{
    Mail::shouldReceive('to->locale->send')->andThrow(new TransportException('Expected response code but got '.$code.' for dest0@example.com', $code));
}

test('CA-COM-011: el payload lleva centro, idioma y prioridad, sin datos personales; se despacha tras confirmar y con timeout por debajo de 90 s', function (): void {
    [$tenant, [$user]] = notifTenant('notif-payload', ['de']);

    $job = notifJob($tenant, $user->id);
    $payload = serialize($job);

    expect($job->tenantId)->toBe($tenant->id)
        ->and($job->recipientLocale)->toBe('de')
        ->and($job->afterCommit)->toBeTrue()
        ->and($job->queue)->toBe('notify')
        ->and($job->timeout)->toBeLessThan(90)
        ->and($job->tries)->toBe(3)
        ->and($payload)->not->toContain($user->email)->not->toContain('Lucía')->not->toContain('Marta')
        ->and(config('mail.mailers.smtp.timeout'))->toBeGreaterThan(0)->toBeLessThan($job->timeout);
});

test('RN-COM-12: la espera entre reintentos es corta en urgente y creciente en normal y masiva', function (): void {
    expect((new DeliverNotification(1, 1, 'es-ES', NotificationPriority::Urgente))->backoff())->toBe([10, 30])
        ->and((new DeliverNotification(1, 1, 'es-ES', NotificationPriority::Normal))->backoff())->toBe([60, 300])
        ->and((new DeliverNotification(1, 1, 'es-ES', NotificationPriority::Masiva))->backoff())->toBe([60, 300]);
});

test('RN-COM-11: envía una vez, marca enviado y una reejecución no duplica el correo', function (): void {
    [$tenant, [$user]] = notifTenant('notif-send');
    $job = notifJob($tenant, $user->id);

    expect(runNotifJob($job))->toBeNull();
    expect(runNotifJob($job))->toBeNull();

    $delivery = theDelivery($tenant);
    expect(sentMessages())->toHaveCount(1)
        ->and($delivery->status)->toBe(NotificationDeliveryStatus::Enviado)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->sent_at)->not->toBeNull();
});

test('ADR-079 §4.10.7: en simulación se recorre el camino sin llamar al proveedor', function (): void {
    [$tenant, [$user]] = notifTenant('notif-simulate');
    notifInTenant($tenant, fn () => app(Notifier::class)->notify('prueba.masivo', [$user->id], simulate: true));

    runNotifJob(Queue::pushed(DeliverNotification::class)->first());

    expect(sentMessages())->toBe([])->and(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Enviado);
});

test('RN-COM-15 CA-COM-011: el trabajo de un centro suspendido o eliminado se descarta sin enviar', function (TenantStatus $status): void {
    [$tenant, [$user]] = notifTenant('notif-closed');
    $job = notifJob($tenant, $user->id);
    DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->update(['status' => $status->value]);

    runNotifJob($job);

    expect(sentMessages())->toBe([])
        ->and(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Omitido)
        ->and(theDelivery($tenant)->skip_reason)->toBe(NotificationSkipReason::CentroInactivo);
})->with([TenantStatus::Suspendido, TenantStatus::Eliminado]);

test('REQ-CORE-007 RN-COM-14: un aviso caducado antes del envío queda omitido y no se envía (#1002)', function (): void {
    [$tenant, [$user]] = notifTenant('notif-expired');
    notifInTenant($tenant, fn () => app(Notifier::class)->notify('prueba.masivo', [$user->id], expiresAt: now()->addHour()));
    $job = Queue::pushed(DeliverNotification::class)->first();
    $this->travel(2)->hours();

    runNotifJob($job);

    expect(sentMessages())->toBe([])
        ->and(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Omitido)
        ->and(theDelivery($tenant)->skip_reason)->toBe(NotificationSkipReason::Caducado);
});

test('funcional.md §5: un usuario dado de baja entre la emisión y el envío queda omitido', function (): void {
    [$tenant, [$user]] = notifTenant('notif-inactive');
    $job = notifJob($tenant, $user->id);
    notifInTenant($tenant, fn () => User::query()->whereKey($user->id)->update(['status' => UserStatus::Inactivo]));

    runNotifJob($job);

    expect(sentMessages())->toBe([])
        ->and(theDelivery($tenant)->skip_reason)->toBe(NotificationSkipReason::UsuarioInactivo);
});

test('CA-COM-016 RN-COM-12: tres intentos y fallido con motivo normalizado, sin la dirección en el error ni en la consulta del emisor', function (): void {
    [$tenant, [$user]] = notifTenant('notif-fail');
    notifInTenant($tenant, fn () => app(Notifier::class)->notify('prueba.urgente', [$user->id], originKey: 'prueba.u'));
    $job = Queue::pushed(DeliverNotification::class)->first();
    failingMail(451);

    $first = runNotifJob($job);
    expect($first)->not->toBeNull()
        ->and($first->getMessage())->toContain('rechazo_temporal')->not->toContain('example.com')
        ->and($first->getPrevious())->toBeNull()
        ->and(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Pendiente);
    runNotifJob($job);
    runNotifJob($job);

    $delivery = theDelivery($tenant);
    $states = notifInTenant($tenant, fn () => app(Notifier::class)->deliveryStatesByOrigin('prueba', 'prueba.u'));
    $email = collect($states)->firstWhere('channel', NotificationChannel::Email);

    expect($delivery->status)->toBe(NotificationDeliveryStatus::Fallido)
        ->and($delivery->attempts)->toBe(3)
        ->and($delivery->failed_at)->not->toBeNull()
        ->and($email->status)->toBe(NotificationDeliveryStatus::Fallido)
        ->and($email->failureReason)->toBe(NotificationFailureReason::RechazoTemporal);
});

test('RN-COM-12: el motivo se normaliza según el código SMTP', function (int $code, NotificationFailureReason $reason): void {
    [$tenant, [$user]] = notifTenant('notif-reason');
    $job = notifJob($tenant, $user->id);
    failingMail($code);

    runNotifJob($job);

    expect(theDelivery($tenant)->failure_reason)->toBe($reason->value);
})->with([
    [550, NotificationFailureReason::RechazoPermanente],
    [451, NotificationFailureReason::RechazoTemporal],
    [421, NotificationFailureReason::ProveedorNoDisponible],
    [0, NotificationFailureReason::ProveedorNoDisponible],
]);

test('RN-COM-12: failed() deja en estado terminal una entrega que seguía pendiente', function (): void {
    [$tenant, [$user]] = notifTenant('notif-failed-hook');
    $job = notifJob($tenant, $user->id);

    $job->failed(new RuntimeException('muerto'));

    expect(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Fallido)
        ->and(theDelivery($tenant)->failure_reason)->toBe(NotificationFailureReason::ErrorInterno->value);
});

test('operacion.md §2 ADR-079 §4.8.5: con el circuito abierto el trabajo vuelve a la cola con retraso sin gastar intentos', function (): void {
    [$tenant, [$user]] = notifTenant('notif-breaker');
    $job = notifJob($tenant, $user->id);
    $breaker = app(NotificationCircuitBreaker::class);

    foreach (range(1, (int) config('core.notification_breaker.tenant_threshold')) as $i) {
        $breaker->recordFailure(NotificationChannel::Email, $tenant->id);
    }

    expect($breaker->isOpen(NotificationChannel::Email, $tenant->id))->toBeTrue()
        ->and($breaker->isOpen(NotificationChannel::Email, $tenant->id + 1000000))->toBeFalse();

    runNotifJob($job);

    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $j): bool => $j->delay === $breaker->openSeconds() && $j->deliveryId === $job->deliveryId);
    expect(sentMessages())->toBe([])
        ->and(theDelivery($tenant)->attempts)->toBe(0)
        ->and(theDelivery($tenant)->status)->toBe(NotificationDeliveryStatus::Pendiente);

    $breaker->recordSuccess(NotificationChannel::Email, $tenant->id);
    expect($breaker->isOpen(NotificationChannel::Email, $tenant->id))->toBeFalse();
});

test('CA-COM-012 INV-001: el trabajo de un centro no toca la entrega de otro', function (): void {
    [$tenantA, [$userA]] = notifTenant('notif-job-a');
    [$tenantB] = notifTenant('notif-job-b');
    $job = notifJob($tenantA, $userA->id);

    runNotifJob(new DeliverNotification($tenantB->id, $job->deliveryId, 'es-ES', NotificationPriority::Normal));

    expect(sentMessages())->toBe([])->and(theDelivery($tenantA)->status)->toBe(NotificationDeliveryStatus::Pendiente);
});

test('INV-003 funcional.md §12.8: entregar y fallar no escriben en audit_logs', function (): void {
    [$tenant, [$user]] = notifTenant('notif-job-audit');
    $job = notifJob($tenant, $user->id);
    $before = notifInTenant($tenant, fn (): int => DB::table('audit_logs')->count());

    runNotifJob($job);
    $job->failed(null);

    expect(notifInTenant($tenant, fn (): int => DB::table('audit_logs')->count()))->toBe($before);
});
