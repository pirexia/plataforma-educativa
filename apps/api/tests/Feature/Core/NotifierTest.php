<?php

use App\Modules\Core\Domain\InvalidNotificationException;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Modules\Core\Domain\Notifier;
use App\Modules\Core\Domain\UnknownNotificationTypeException;
use App\Modules\Core\Infrastructure\Jobs\DeliverNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * REQ-CORE-007 (1.19a-1): contrato `Notifier` (`REQ-COM` `funcional.md §9.1`,
 * `§12.2`). La cola se simula: el envío está en `DeliverNotificationTest`.
 */
beforeEach(fn () => Queue::fake());

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-COM-001 RN-COM-01: un tipo no declarado lanza la excepción del catálogo y no crea nada', function (): void {
    [$tenant, [$user]] = notifTenant('notif-unknown');

    expect(fn () => notifSend($tenant, [$user->id], 'com.no_existe'))->toThrow(UnknownNotificationTypeException::class)
        ->and(notifCounts($tenant))->toBe(['notifications' => 0, 'deliveries' => 0]);
    Queue::assertNotPushed(DeliverNotification::class);
});

test('REQ-CORE-007 RN-COM-03 RN-COM-07: crea el aviso y la entrega pendiente con clave y parámetros, nunca el texto', function (): void {
    [$tenant, [$user]] = notifTenant('notif-create');

    $result = notifSend($tenant, [$user->id], originKey: 'prueba.origen.1');

    notifInTenant($tenant, function () use ($result, $user): void {
        $notification = Notification::query()->sole();
        $delivery = NotificationDelivery::query()->sole();

        expect($result->notificationIds)->toBe([$user->id => $notification->public_id])
            ->and($result->discarded)->toBe([])
            ->and($notification->type_code)->toBe('prueba.aviso')
            ->and($notification->params)->toEqual(['referencia' => 'R-1', 'alumno' => 'Lucía'])
            ->and($notification->link)->toBe('/avisos')
            ->and($notification->origin_key)->toBe('prueba.origen.1')
            ->and($delivery->channel)->toBe(NotificationChannel::Email)
            ->and($delivery->status)->toBe(NotificationDeliveryStatus::Pendiente)
            ->and($delivery->destination_hint)->not->toContain('dest0')
            ->and($delivery->destination_hint)->toContain('***@')
            ->and($delivery->opaque_ref)->toHaveLength(40);
    });
    Queue::assertPushed(DeliverNotification::class, 1);
});

test('CA-COM-005 RN-COM-11: la misma clave de idempotencia da un solo aviso, una entrega y un trabajo', function (): void {
    [$tenant, [$user]] = notifTenant('notif-idem');

    $first = notifSend($tenant, [$user->id], idempotencyKey: 'clave-1');
    $second = notifSend($tenant, [$user->id, $user->id], idempotencyKey: 'clave-1');

    expect($second->notificationIds)->toBe($first->notificationIds)
        ->and(notifCounts($tenant))->toBe(['notifications' => 1, 'deliveries' => 1]);
    Queue::assertPushed(DeliverNotification::class, 1);
});

test('CA-COM-005 RN-COM-11: en un mismo lote, los ya emitidos devuelven su aviso y los nuevos se crean con su autoría y entrega', function (): void {
    [$tenant, [$first, $second]] = notifTenant('notif-batch', ['es-ES', 'de']);
    $previous = notifSend($tenant, [$first->id], idempotencyKey: 'lote')->notificationIds[$first->id];

    $result = notifSend($tenant, [$second->id, $first->id], idempotencyKey: 'lote');

    expect(array_keys($result->notificationIds))->toBe([$first->id, $second->id])
        ->and($result->notificationIds[$first->id])->toBe($previous)
        ->and(notifCounts($tenant))->toBe(['notifications' => 2, 'deliveries' => 2]);
    notifInTenant($tenant, function () use ($tenant): void {
        expect(Notification::query()->whereNull('created_at')->orWhereNull('public_id')->count())->toBe(0)
            ->and(NotificationDelivery::query()->where('tenant_id', $tenant->id)->whereNotNull('queued_at')->count())->toBe(2);
    });
    Queue::assertPushed(DeliverNotification::class, 2);
    Queue::assertPushed(DeliverNotification::class, fn (DeliverNotification $job): bool => $job->recipientLocale === 'de');
});

test('CA-COM-004 RN-COM-10: un aviso urgente encola en notify-urgent un trabajo por canal utilizable; push sin suscripción queda omitido', function (): void {
    [$tenant, [$user]] = notifTenant('notif-urgent');

    notifSend($tenant, [$user->id], 'prueba.urgente');
    notifSend($tenant, [$user->id], 'prueba.masivo');

    Queue::assertPushedOn('notify-urgent', DeliverNotification::class);
    Queue::assertPushedOn('notify-bulk', DeliverNotification::class);
    notifInTenant($tenant, function (): void {
        $push = NotificationDelivery::query()->where('channel', 'push')->sole();

        expect($push->status)->toBe(NotificationDeliveryStatus::Omitido)
            ->and($push->skip_reason)->toBe(NotificationSkipReason::SinSuscripcion)
            ->and($push->queued_at)->toBeNull();
    });
});

test('REQ-CORE-007 RN-COM-05 RN-COM-06: la informativa o comercial queda omitida por defecto, con el aviso creado y sin trabajo', function (): void {
    [$tenant, [$user]] = notifTenant('notif-comercial');

    notifSend($tenant, [$user->id], 'prueba.comercial');

    notifInTenant($tenant, function (): void {
        $delivery = NotificationDelivery::query()->sole();

        expect($delivery->status)->toBe(NotificationDeliveryStatus::Omitido)
            ->and($delivery->skip_reason)->toBe(NotificationSkipReason::CategoriaNoPermitida);
    });
    Queue::assertNotPushed(DeliverNotification::class);
});

test('REQ-CORE-007 RN-COM-04: los ids que no son usuarios activos del centro se descartan y constan en el resultado', function (): void {
    [$tenantA, [$user]] = notifTenant('notif-discard-a');
    [, [$other]] = notifTenant('notif-discard-b');

    $result = notifSend($tenantA, [$user->id, $other->id, 999999999]);

    expect(array_keys($result->notificationIds))->toBe([$user->id])
        ->and($result->discarded)->toBe([$other->id => NotificationSkipReason::UsuarioInactivo, 999999999 => NotificationSkipReason::UsuarioInactivo])
        ->and(notifCounts($tenantA))->toBe(['notifications' => 1, 'deliveries' => 1]);
});

test('REQ-CORE-007: parámetros, enlace o clave no válidos se rechazan sin crear nada', function (array $params, ?string $link, ?string $key): void {
    [$tenant, [$user]] = notifTenant('notif-invalid');

    expect(fn () => notifInTenant($tenant, fn () => app(Notifier::class)->notify('prueba.aviso', [$user->id], $params, $link, idempotencyKey: $key)))
        ->toThrow(InvalidNotificationException::class)
        ->and(notifCounts($tenant))->toBe(['notifications' => 0, 'deliveries' => 0]);
})->with([
    'falta un parámetro' => [['referencia' => 'a'], '/avisos', null],
    'sobra un parámetro' => [['referencia' => 'a', 'alumno' => 'b', 'otro' => 'c'], '/avisos', null],
    'parámetro con salto de línea' => [['referencia' => "a\nb", 'alumno' => 'c'], '/avisos', null],
    'enlace absoluto' => [['referencia' => 'a', 'alumno' => 'b'], 'https://example.com/x', null],
    'enlace con //' => [['referencia' => 'a', 'alumno' => 'b'], '//example.com', null],
    'enlace con barra invertida' => [['referencia' => 'a', 'alumno' => 'b'], '/\\example.com', null],
    'enlace con tabulador' => [['referencia' => 'a', 'alumno' => 'b'], "/\t/example.com", null],
    'parámetro con salto final (#1001)' => [['referencia' => "a\n", 'alumno' => 'b'], '/avisos', null],
    'enlace con salto final (#1001)' => [['referencia' => 'a', 'alumno' => 'b'], "/avisos\n", null],
    'clave vacía' => [['referencia' => 'a', 'alumno' => 'b'], '/avisos', ''],
    'clave demasiado larga' => [['referencia' => 'a', 'alumno' => 'b'], '/avisos', str_repeat('k', 129)],
]);

test('REQ-CORE-007: un tipo sin enlace no admite enlace', function (): void {
    [$tenant, [$user]] = notifTenant('notif-nolink');

    expect(fn () => notifInTenant($tenant, fn () => app(Notifier::class)->notify('prueba.masivo', [$user->id], [], '/avisos')))
        ->toThrow(InvalidNotificationException::class);
});

test('INV-003 funcional.md §12.8: emitir no escribe en audit_logs', function (): void {
    [$tenant, [$user]] = notifTenant('notif-audit');
    $before = notifInTenant($tenant, fn (): int => DB::table('audit_logs')->count());

    notifSend($tenant, [$user->id]);

    expect(notifInTenant($tenant, fn (): int => DB::table('audit_logs')->count()))->toBe($before)
        ->and(notifCounts($tenant))->toBe(['notifications' => 1, 'deliveries' => 1]);
});

test('CA-COM-016 RN-COM-19: el emisor consulta el estado de sus entregas sin dirección; otro módulo u otro centro no obtienen nada', function (): void {
    [$tenantA, [$userA]] = notifTenant('notif-state-a');
    [$tenantB] = notifTenant('notif-state-b');
    $id = notifSend($tenantA, [$userA->id], originKey: 'prueba.origen')->notificationIds[$userA->id];
    $notifier = app(Notifier::class);

    $states = notifInTenant($tenantA, fn () => $notifier->deliveryStatesByOrigin('prueba', 'prueba.origen'));

    expect($states)->toHaveCount(1)
        ->and($states[0]->notificationPublicId)->toBe($id)
        ->and($states[0]->status)->toBe(NotificationDeliveryStatus::Pendiente)
        ->and(array_keys(get_object_vars($states[0])))->toBe(['notificationPublicId', 'channel', 'status', 'skipReason', 'failureReason'])
        ->and(notifInTenant($tenantA, fn () => $notifier->deliveryStatesFor('prueba', [$id])))->toHaveCount(1)
        ->and(notifInTenant($tenantA, fn () => $notifier->deliveryStatesByOrigin('com', 'prueba.origen')))->toBe([])
        ->and(notifInTenant($tenantA, fn () => $notifier->deliveryStatesFor('com', [$id])))->toBe([])
        ->and(notifInTenant($tenantB, fn () => $notifier->deliveryStatesByOrigin('prueba', 'prueba.origen')))->toBe([])
        ->and(notifInTenant($tenantB, fn () => $notifier->deliveryStatesFor('prueba', [$id])))->toBe([]);
});

test('CA-COM-012 INV-001: dos centros con la misma clave de idempotencia y origen no se ven ni se mezclan', function (): void {
    [$tenantA, [$userA]] = notifTenant('notif-iso-a');
    [$tenantB, [$userB]] = notifTenant('notif-iso-b');

    $a = notifSend($tenantA, [$userA->id], idempotencyKey: 'misma', originKey: 'o');
    $b = notifSend($tenantB, [$userB->id], idempotencyKey: 'misma', originKey: 'o');

    expect($a->notificationIds[$userA->id])->not->toBe($b->notificationIds[$userB->id])
        ->and(notifCounts($tenantA))->toBe(['notifications' => 1, 'deliveries' => 1])
        ->and(notifCounts($tenantB))->toBe(['notifications' => 1, 'deliveries' => 1])
        ->and(notifInTenant($tenantA, fn () => app(Notifier::class)->deliveryStatesByOrigin('prueba', 'o')))->toHaveCount(1);
});
