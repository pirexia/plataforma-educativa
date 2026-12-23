<?php

use App\Modules\Core\Domain\NotificationLimitExceededException;
use App\Modules\Core\Infrastructure\Jobs\DeliverNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * REQ-CORE-007 (1.19a-2): topes del envío masivo (`REQ-COM` `RN-COM-13`,
 * `CA-COM-009`, `funcional.md §12.9`).
 */
beforeEach(fn () => Queue::fake());

afterEach(function (): void {
    Carbon::setTestNow();
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

test('RN-COM-13 §12.9: los topes son 2.000 destinatarios y 20 envíos al día', function (): void {
    expect(config('core.notification_limits'))->toBe(['massive_recipients' => 2000, 'massive_sends_per_day' => 20]);
});

test('CA-COM-009 RN-COM-13: por encima del tope de destinatarios se rechaza entero, sin avisos, entregas ni trabajos', function (): void {
    config(['core.notification_limits.massive_recipients' => 2]);
    [$tenant, $users] = notifTenant('limit-recipients', ['es-ES', 'es-ES', 'es-ES']);
    $ids = array_map(static fn ($u): int => $u->id, $users);

    expect(fn () => notifSend($tenant, $ids, 'prueba.masivo'))->toThrow(NotificationLimitExceededException::class, 'destinatarios_por_envio')
        ->and(notifCounts($tenant))->toBe(['notifications' => 0, 'deliveries' => 0]);
    Queue::assertNotPushed(DeliverNotification::class);

    notifSend($tenant, array_slice($ids, 0, 2), 'prueba.masivo');
    expect(notifCounts($tenant)['notifications'])->toBe(2);
});

test('CA-COM-009 RN-COM-13: agotado el cupo diario se rechaza; al día siguiente se puede, y el de otro centro no se gasta', function (): void {
    config(['core.notification_limits.massive_sends_per_day' => 2]);
    [$tenant, [$user]] = notifTenant('limit-daily');
    [$other, [$otherUser]] = notifTenant('limit-daily-b');
    Carbon::setTestNow('2026-12-23 10:00:00');

    notifSend($tenant, [$user->id], 'prueba.masivo', 'uno');
    notifSend($tenant, [$user->id], 'prueba.masivo', 'dos');
    // Repetir una emisión ya hecha no es otro envío.
    notifSend($tenant, [$user->id], 'prueba.masivo', 'dos');

    expect(fn () => notifSend($tenant, [$user->id], 'prueba.masivo'))->toThrow(NotificationLimitExceededException::class, 'envios_masivos_por_dia')
        ->and(fn () => notifSend($tenant, [$user->id], 'prueba.masivo'))->toThrow(NotificationLimitExceededException::class)
        ->and(notifCounts($tenant))->toBe(['notifications' => 2, 'deliveries' => 2]);
    Queue::assertPushed(DeliverNotification::class, 2);

    notifSend($other, [$otherUser->id], 'prueba.masivo');
    expect(notifCounts($other)['notifications'])->toBe(1);

    Carbon::setTestNow('2026-12-24 00:00:01');
    notifSend($tenant, [$user->id], 'prueba.masivo');
    expect(notifCounts($tenant)['notifications'])->toBe(3);
});

test('RN-COM-13: urgente y los avisos que no son masivos no consumen cupo', function (): void {
    config(['core.notification_limits' => ['massive_recipients' => 0, 'massive_sends_per_day' => 0]]);
    [$tenant, [$user]] = notifTenant('limit-exempt');

    notifSend($tenant, [$user->id], 'prueba.urgente');
    notifSend($tenant, [$user->id]);

    expect(notifCounts($tenant)['notifications'])->toBe(2);
});

test('CA-COM-009 RN-COM-13: reutilizar la clave con destinatarios nuevos es otro envío y consume cupo (#1025, #1026)', function (): void {
    config(['core.notification_limits.massive_sends_per_day' => 2]);
    [$tenant, [$a, $b, $c]] = notifTenant('limit-key', ['es-ES', 'es-ES', 'es-ES']);

    notifSend($tenant, [$a->id], 'prueba.masivo', 'misma');
    notifSend($tenant, [$a->id, $b->id], 'prueba.masivo', 'misma');

    expect(fn () => notifSend($tenant, [$c->id], 'prueba.masivo', 'misma'))->toThrow(NotificationLimitExceededException::class, 'envios_masivos_por_dia')
        ->and(notifCounts($tenant)['notifications'])->toBe(2);

    // Todos tienen ya su aviso: es un reintento.
    notifSend($tenant, [$b->id, $a->id], 'prueba.masivo', 'misma');
    expect(notifCounts($tenant)['notifications'])->toBe(2);
});
