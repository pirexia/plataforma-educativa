<?php

use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationPriority;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * REQ-CORE-007 (1.19a-1), `REQ-COM` `datos.md §1.1, §1.2, §3`: esquema de
 * avisos y entregas (`INV-001`, `INV-003`, `RN-COM-11`, `RN-COM-17`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @param array<string, mixed> $attributes */
function makeNotification(int $recipientId, array $attributes = []): Notification
{
    return Notification::create([
        'recipient_user_id' => $recipientId,
        'type_code' => 'core.prueba',
        'category' => NotificationCategory::ServicioEducativo,
        'priority' => NotificationPriority::Normal,
        ...$attributes,
    ]);
}

/** @param array<string, mixed> $attributes */
function makeDelivery(Notification $notification, array $attributes = []): NotificationDelivery
{
    return NotificationDelivery::create([
        'notification_id' => $notification->id,
        'channel' => NotificationChannel::Email,
        'status' => NotificationDeliveryStatus::Pendiente,
        'opaque_ref' => Str::random(40),
        ...$attributes,
    ]);
}

/** Ejecuta `$insert` en un *savepoint* y devuelve el SQLSTATE del error, o `null` si no falla. */
function notifSqlState(Closure $insert): ?string
{
    try {
        DB::transaction($insert);
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }

    return null;
}

test('REQ-CORE-007: aviso y entrega guardan sus valores por defecto y public_id', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-defaults');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $notification = makeNotification($admin->id)->refresh();
        $delivery = makeDelivery($notification)->refresh();

        expect($notification->public_id)->toHaveLength(26)
            ->and($notification->params)->toBe([])
            ->and($notification->read_at)->toBeNull()
            ->and($delivery->public_id)->toHaveLength(26)
            ->and($delivery->attempts)->toBe(0)
            ->and($delivery->simulated)->toBeFalse();
    });
});

test('REQ-CORE-007 RN-COM-02 RN-COM-17: los CHECK admiten exactamente los enumerados del dominio', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-enums');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        foreach (NotificationCategory::cases() as $category) {
            makeNotification($admin->id, ['category' => $category]);
        }

        foreach (NotificationPriority::cases() as $priority) {
            makeNotification($admin->id, ['priority' => $priority]);
        }

        foreach (NotificationChannel::cases() as $channel) {
            makeDelivery(makeNotification($admin->id), ['channel' => $channel]);
        }

        foreach (NotificationDeliveryStatus::cases() as $status) {
            makeDelivery(makeNotification($admin->id), [
                'status' => $status,
                'skip_reason' => $status === NotificationDeliveryStatus::Omitido ? NotificationSkipReason::Preferencia : null,
            ]);
        }

        foreach (NotificationSkipReason::cases() as $reason) {
            makeDelivery(makeNotification($admin->id), ['status' => NotificationDeliveryStatus::Omitido, 'skip_reason' => $reason]);
        }

        expect(Notification::count())->toBeGreaterThan(0);
    });
});

test('REQ-CORE-007: los CHECK de notifications rechazan valores fuera de regla', function (array $overrides): void {
    [$tenant, $admin] = provisionCoreTenant('notif-checks');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin, $overrides): void {
        $row = [
            'public_id' => (string) Str::ulid(),
            'recipient_user_id' => $admin->id,
            'type_code' => 'core.prueba',
            'category' => 'urgente',
            'priority' => 'urgente',
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ];

        expect(notifSqlState(fn () => DB::table('notifications')->insert($row)))->toBe('23514');
    });
})->with([
    'categoría' => [['category' => 'publicidad']],
    'prioridad' => [['priority' => 'alta']],
    'tipo sin módulo' => [['type_code' => 'prueba']],
    'enlace externo' => [['link' => 'https://example.com/x']],
    'enlace relativo al protocolo' => [['link' => '//example.com']],
    'params no objeto' => [['params' => '[1]']],
    'clave vacía' => [['idempotency_key' => '']],
    'clave larga' => [['idempotency_key' => str_repeat('k', 129)]],
]);

test('REQ-CORE-007: los CHECK de notification_deliveries rechazan valores fuera de regla', function (array $overrides): void {
    [$tenant, $admin] = provisionCoreTenant('notif-delivery-checks');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin, $overrides): void {
        $row = [
            'public_id' => (string) Str::ulid(),
            'notification_id' => makeNotification($admin->id)->id,
            'channel' => 'email',
            'status' => 'pendiente',
            'opaque_ref' => 'ref',
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ];

        expect(notifSqlState(fn () => DB::table('notification_deliveries')->insert($row)))->toBe('23514');
    });
})->with([
    'canal' => [['channel' => 'fax']],
    'estado' => [['status' => 'leido']],
    'omitido sin motivo' => [['status' => 'omitido']],
    'motivo sin omitido' => [['skip_reason' => 'preferencia']],
    'motivo desconocido' => [['status' => 'omitido', 'skip_reason' => 'otro']],
    'intentos negativos' => [['attempts' => -1]],
    'indicio largo' => [['destination_hint' => str_repeat('a', 65)]],
]);

test('CA-COM-005 RN-COM-11: una entrega por (aviso, canal), una clave de idempotencia por destinatario y tipo, referencia opaca única', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-unique');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $notification = makeNotification($admin->id, ['idempotency_key' => 'k1']);
        makeDelivery($notification, ['opaque_ref' => 'ref-1']);

        expect(notifSqlState(fn () => makeNotification($admin->id, ['idempotency_key' => 'k1'])))->toBe('23505')
            ->and(notifSqlState(fn () => makeDelivery($notification)))->toBe('23505')
            ->and(notifSqlState(fn () => makeDelivery(makeNotification($admin->id), ['opaque_ref' => 'ref-1'])))->toBe('23505');

        // Sin clave no hay deduplicación; otro canal del mismo aviso sí cabe.
        makeNotification($admin->id);
        makeNotification($admin->id);
        makeDelivery($notification, ['channel' => NotificationChannel::Push]);

        expect($notification->deliveries()->count())->toBe(2);
    });
});

test('CA-COM-012 INV-001: otro centro no ve, ni cambia, ni puede colgar entregas de los avisos ajenos', function (): void {
    [$tenantA, $adminA] = provisionCoreTenant('notif-iso-a');
    [$tenantB, $adminB] = provisionCoreTenant('notif-iso-b');
    $context = app(TenantContext::class);

    $noteA = $context->runFor($tenantA->id, function () use ($adminA) {
        $note = makeNotification($adminA->id);
        makeDelivery($note);

        return $note;
    });

    $context->runFor($tenantB->id, function () use ($adminA, $adminB, $noteA): void {
        makeDelivery(makeNotification($adminB->id));

        expect(Notification::count())->toBe(1)
            ->and(NotificationDelivery::count())->toBe(1)
            ->and(Notification::find($noteA->id))->toBeNull()
            // RLS, sin el scope del ORM.
            ->and(DB::table('notifications')->where('id', $noteA->id)->count())->toBe(0)
            ->and(DB::table('notifications')->where('id', $noteA->id)->update(['read_at' => now()]))->toBe(0)
            ->and(DB::table('notification_deliveries')->where('notification_id', $noteA->id)->delete())->toBe(0)
            // La clave foránea compuesta impide apuntar a un aviso o usuario de otro centro.
            ->and(notifSqlState(fn () => makeDelivery($noteA, ['channel' => NotificationChannel::Push])))->toBe('23503')
            ->and(notifSqlState(fn () => makeNotification($adminA->id)))->toBe('23503');
    });
});

test('INV-003 funcional.md §12.8: crear, entregar, fallar y marcar como leído no escriben en audit_logs', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-audit');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $before = DB::table('audit_logs')->count();

        $notification = makeNotification($admin->id);
        $delivery = makeDelivery($notification);
        $delivery->update(['status' => NotificationDeliveryStatus::Fallido, 'failure_reason' => 'x', 'failed_at' => now()]);
        $notification->update(['read_at' => now()]);

        expect(DB::table('audit_logs')->count())->toBe($before)
            ->and($notification->refresh()->read_at)->not->toBeNull()
            ->and($delivery->refresh()->status)->toBe(NotificationDeliveryStatus::Fallido);
    });
});
