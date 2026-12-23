<?php

use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Infrastructure\Jobs\PurgeExpiredNotifications;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * REQ-CORE-007 (1.19a-1), `OPEN-079-09`: retención de 12 meses de avisos y
 * entregas, purga física por lotes y por centro (`INV-001`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Crea en el centro en curso un aviso con su entrega, creados hace `$months` meses, y devuelve el id. */
function agedNotification(int $recipientId, int $months): int
{
    $at = now()->subMonths($months);

    $note = new Notification([
        'recipient_user_id' => $recipientId,
        'type_code' => 'core.prueba',
        'category' => 'servicio_educativo',
        'priority' => 'normal',
    ]);
    $note->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

    NotificationDelivery::create([
        'notification_id' => $note->id,
        'channel' => 'email',
        'status' => 'enviado',
        'opaque_ref' => Str::random(40),
    ]);

    return $note->id;
}

test('OPEN-079-09: la purga borra físicamente, por lotes, solo lo anterior a 12 meses del centro en curso', function (): void {
    [$tenantA, $adminA] = provisionCoreTenant('notif-purge-a');
    [$tenantB, $adminB] = provisionCoreTenant('notif-purge-b');
    $context = app(TenantContext::class);
    config(['core.notification_purge_batch_size' => 2]);

    $keptId = $context->runFor($tenantA->id, function () use ($adminA): int {
        foreach (range(1, 5) as $i) {
            agedNotification($adminA->id, 13);
        }

        return agedNotification($adminA->id, 11);
    });
    $context->runFor($tenantB->id, function () use ($adminB): void {
        agedNotification($adminB->id, 13);
    });

    $context->runFor($tenantA->id, function () use ($tenantA): void {
        PurgeExpiredNotifications::dispatch($tenantA->id);
    });

    $context->runFor($tenantA->id, function () use ($keptId): void {
        expect(Notification::withTrashed()->pluck('id')->all())->toBe([$keptId])
            ->and(NotificationDelivery::withTrashed()->count())->toBe(1);
    });
    $context->runFor($tenantB->id, function (): void {
        expect(Notification::count())->toBe(1)->and(NotificationDelivery::count())->toBe(1);
    });
});

test('OPEN-079-09: core:purge-notifications despacha un trabajo por centro activo a core-maintenance', function (): void {
    [$tenantA] = provisionCoreTenant('notif-cmd-a');
    [$tenantB] = provisionCoreTenant('notif-cmd-b');
    Queue::fake();

    $this->artisan('core:purge-notifications')->assertSuccessful();

    foreach ([$tenantA, $tenantB] as $tenant) {
        Queue::assertPushedOn('core-maintenance', PurgeExpiredNotifications::class, fn ($job) => $job->tenantId === $tenant->id);
    }
});

test('OPEN-079-09: la retención se aplica también a un centro suspendido, en baja o eliminado sin purga física (#1003)', function (TenantStatus $status, bool $trashed): void {
    [$tenant, $admin] = provisionCoreTenant('notif-purge-closed');
    $context = app(TenantContext::class);
    $context->runFor($tenant->id, function () use ($admin): void {
        agedNotification($admin->id, 13);
    });
    DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)
        ->update(['status' => $status->value, 'deleted_at' => $trashed ? now() : null]);

    $this->artisan('core:purge-notifications')->assertSuccessful();

    $context->runFor($tenant->id, function (): void {
        expect(Notification::withTrashed()->count())->toBe(0)->and(NotificationDelivery::withTrashed()->count())->toBe(0);
    });
})->with([
    'suspendido' => [TenantStatus::Suspendido, false],
    'en baja' => [TenantStatus::EnBaja, false],
    'eliminado' => [TenantStatus::Eliminado, true],
]);

test('OPEN-079-09: core:purge-notifications está programada a diario', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command ?? '', 'core:purge-notifications'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 0 * * *');
});
