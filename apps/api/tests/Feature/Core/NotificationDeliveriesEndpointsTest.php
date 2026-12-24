<?php

use App\Models\AuditLog;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;

/**
 * REQ-CORE-007 (1.19a-2): traza de entregas (`REQ-COM` `api.md §1.1`,
 * `CA-COM-012`, `-013`).
 */
beforeEach(fn () => Queue::fake());

afterEach(function (): void {
    Carbon::setTestNow();
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

function deliveriesGet(Tenant $tenant, object $user, string $suffix = ''): TestResponse
{
    resetSessionState();

    return test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/notification-deliveries'.$suffix));
}

test('CA-COM-013 INV-002: sin entrega_aviso.leer, 403 en el listado y en el detalle', function (): void {
    [$tenant, [$user]] = notifTenant('trace-perm');
    notifSend($tenant, [$user->id]);
    $delivery = notifInTenant($tenant, fn () => NotificationDelivery::query()->sole()->public_id);
    $none = AcadApiHelpers::userWith($tenant, notifAdmin($tenant), 'sintraza', ['usuario.leer']);

    deliveriesGet($tenant, $none)->assertForbidden();
    deliveriesGet($tenant, $none, "/{$delivery}")->assertForbidden();
});

test('CA-COM-013 ADR-079 §4.9.3: estados e indicio enmascarado, sin dirección, cuerpo ni parámetros', function (): void {
    [$tenant, [$user]] = notifTenant('trace-shape');
    notifSend($tenant, [$user->id]);

    $response = deliveriesGet($tenant, notifAdmin($tenant))->assertOk();
    $row = $response->json('data')[0];

    expect(array_keys($row))->toBe(['public_id', 'type', 'channel', 'status', 'skip_reason', 'failure_reason', 'attempts', 'recipient',
        'destination_hint', 'created_at', 'queued_at', 'sent_at', 'delivered_at', 'failed_at'])
        ->and($row['type'])->toBe('prueba.aviso')
        ->and($row['status'])->toBe('pendiente')
        ->and($row['recipient']['public_id'])->toBe($user->public_id)
        ->and($row['recipient']['display_name'])->toContain('Marta')
        ->and($row['destination_hint'])->toContain('***@')
        ->and($response->json('meta'))->toBe(['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1])
        ->and($response->getContent())->not->toContain($user->email)->not->toContain('Lucía')->not->toContain('R-1');

    expect(deliveriesGet($tenant, notifAdmin($tenant), "/{$row['public_id']}")->assertOk()->json('data'))->toBe($row);
});

test('api.md §1.1: filtra por estado, canal, tipo, destinatario, origen y fechas; un filtro desconocido es 422', function (): void {
    [$tenant, [$a, $b]] = notifTenant('trace-filter', ['es-ES', 'es-ES']);
    Carbon::setTestNow('2026-12-01 10:00:00');
    notifSend($tenant, [$a->id], originKey: 'prueba.origen');
    Carbon::setTestNow('2026-12-10 10:00:00');
    notifSend($tenant, [$b->id], 'prueba.urgente');
    Carbon::setTestNow();
    $admin = notifAdmin($tenant);
    $total = fn (string $query): int => deliveriesGet($tenant, $admin, "?{$query}")->assertOk()->json('meta.total');

    // `prueba.aviso`: correo; `prueba.urgente`: correo (pendiente) y push (sin suscripción).
    expect($total(''))->toBe(3)
        ->and($total('status=omitido'))->toBe(1)
        ->and($total('status=omitido,pendiente'))->toBe(3)
        ->and($total('channel=push'))->toBe(1)
        ->and($total('type=prueba.aviso'))->toBe(1)
        ->and($total("recipient={$b->public_id}"))->toBe(2)
        ->and($total('origin=prueba.origen'))->toBe(1)
        ->and($total('from=2026-12-02'))->toBe(2)
        ->and($total('to=2026-12-01'))->toBe(1)
        ->and($total('per_page=2&page=2'))->toBe(3)
        ->and(deliveriesGet($tenant, $admin)->json('data.0.type'))->toBe('prueba.urgente');

    foreach (['status=raro', 'channel=paloma', 'recipient=1', 'from=ayer-no', 'otro=1', 'per_page=1000'] as $query) {
        deliveriesGet($tenant, $admin, "?{$query}")->assertStatus(422);
    }
});

test('CA-COM-012 INV-001: la traza de un centro no aparece, ni se cuenta, ni se abre desde otro', function (): void {
    [$a, [$userA]] = notifTenant('trace-iso-a');
    [$b] = notifTenant('trace-iso-b');
    notifSend($a, [$userA->id]);
    $delivery = notifInTenant($a, fn () => NotificationDelivery::query()->sole()->public_id);
    $adminB = notifAdmin($b);

    expect(deliveriesGet($b, $adminB)->assertOk()->json('meta.total'))->toBe(0)
        ->and(deliveriesGet($b, $adminB, "?recipient={$userA->public_id}")->assertOk()->json('meta.total'))->toBe(0);
    deliveriesGet($b, $adminB, "/{$delivery}")->assertNotFound();
});

test('REQ-CORE-007 INV-003: consultar la traza deja una lectura sin valores por destinatario, también en el detalle', function (): void {
    [$tenant, [$a, $b]] = notifTenant('trace-audit', ['es-ES', 'es-ES']);
    notifSend($tenant, [$a->id, $b->id]);
    notifSend($tenant, [$a->id]);
    $admin = notifAdmin($tenant);
    $reads = fn () => notifInTenant($tenant, fn () => AuditLog::query()->where('auditable_type', 'user')->where('event', 'read')->orderBy('id')->get());

    deliveriesGet($tenant, $admin)->assertOk();

    $rows = $reads();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('context', 'auditable_public_id')->all())->toEqual([
            $a->public_id => ['purpose' => 'traza_avisos', 'entries' => 2],
            $b->public_id => ['purpose' => 'traza_avisos', 'entries' => 1],
        ])
        ->and($rows->pluck('changes')->filter())->toBeEmpty()
        ->and($rows->pluck('actor_user_id')->unique()->all())->toBe([$admin->id]);

    $delivery = notifInTenant($tenant, fn () => NotificationDelivery::query()->orderByDesc('id')->firstOrFail()->public_id);
    deliveriesGet($tenant, $admin, "/{$delivery}")->assertOk();

    expect($reads())->toHaveCount(3)
        ->and($reads()->last()->auditable_public_id)->toBe($a->public_id);
});
