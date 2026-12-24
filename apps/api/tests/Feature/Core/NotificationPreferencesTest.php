<?php

use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\Models\NotificationPreference;
use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\FamUnitTestHelpers;

/**
 * REQ-CORE-007 (1.19a-2): preferencias propias y su aplicación en el motor
 * (`REQ-COM` `funcional.md §4.1`, `§9.1`, `api.md §1.1`).
 */
beforeEach(fn () => Queue::fake());

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

/** @return array<string, array{enabled: bool, optional: bool, source: string}> por «categoría|canal» */
function prefMatrix(Tenant $tenant, object $user): array
{
    resetSessionState();
    $data = test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notification-preferences'))->assertOk()->json('data');
    $matrix = [];

    foreach ($data as $cell) {
        $matrix["{$cell['category']}|{$cell['channel']}"] = ['enabled' => $cell['enabled'], 'optional' => $cell['optional'], 'source' => $cell['source']];
    }

    return $matrix;
}

/** @param list<array{string, string, bool}> $cells */
function prefPut(Tenant $tenant, object $user, array $cells): TestResponse
{
    resetSessionState();

    return test()->actingAs($user)->putJson(coreApiUrl($tenant->slug, '/me/notification-preferences'), [
        'preferences' => array_map(static fn (array $c): array => ['category' => $c[0], 'channel' => $c[1], 'enabled' => $c[2]], $cells),
    ]);
}

/** @return list<array{string, string|null}> estado y motivo de cada entrega de correo, por orden de creación */
function prefDeliveries(Tenant $tenant): array
{
    return notifInTenant($tenant, static fn (): array => NotificationDelivery::query()->where('channel', 'email')->orderBy('id')->get()
        ->map(fn (NotificationDelivery $d): array => [$d->status->value, $d->skip_reason?->value])->all());
}

test('api.md §1.1 RN-COM-05: la matriz por defecto es la del producto, con las categorías fijas marcadas y sin sms', function (): void {
    [$tenant, [$user]] = notifTenant('pref-default');

    $matrix = prefMatrix($tenant, $user);

    expect($matrix)->toHaveCount(12)
        ->and($matrix['servicio_educativo|email'])->toBe(['enabled' => true, 'optional' => true, 'source' => 'producto'])
        ->and($matrix['administracion_plataforma|push'])->toBe(['enabled' => true, 'optional' => true, 'source' => 'producto'])
        ->and($matrix['seguridad_cuenta|email'])->toBe(['enabled' => true, 'optional' => false, 'source' => 'producto'])
        ->and($matrix['urgente|push']['optional'])->toBeFalse()
        ->and($matrix['obligacion_contractual_legal|email']['optional'])->toBeFalse()
        ->and($matrix['informativa_comercial|email'])->toBe(['enabled' => false, 'optional' => false, 'source' => 'producto']);
});

test('CA-COM-002 RN-COM-05: con el correo desactivado por el usuario hay aviso y la entrega queda omitida por preferencia', function (): void {
    [$tenant, [$user, $other]] = notifTenant('pref-off', ['es-ES', 'es-ES']);

    prefPut($tenant, $user, [['servicio_educativo', 'email', false]])->assertOk();
    notifSend($tenant, [$user->id, $other->id]);

    expect(notifCounts($tenant)['notifications'])->toBe(2)
        ->and(prefDeliveries($tenant))->toBe([['omitido', 'preferencia'], ['pendiente', null]]);
});

test('RN-COM-05: usuario antes que centro, centro antes que producto', function (): void {
    [$tenant, [$inherits, $opts]] = notifTenant('pref-order', ['es-ES', 'es-ES']);
    notifInTenant($tenant, static fn () => NotificationTenantDefault::query()->create(['category' => 'servicio_educativo', 'channel' => 'email', 'enabled' => false]));
    prefPut($tenant, $opts, [['servicio_educativo', 'email', true]])->assertOk();

    notifSend($tenant, [$inherits->id, $opts->id]);

    expect(prefDeliveries($tenant))->toBe([['omitido', 'preferencia'], ['pendiente', null]])
        ->and(prefMatrix($tenant, $inherits)['servicio_educativo|email'])->toBe(['enabled' => false, 'optional' => true, 'source' => 'centro'])
        ->and(prefMatrix($tenant, $opts)['servicio_educativo|email'])->toBe(['enabled' => true, 'optional' => true, 'source' => 'usuario']);
});

test('CA-COM-003 CA-COM-017 RN-COM-06: desactivar una categoría fija es 422 y no guarda nada', function (string $category): void {
    [$tenant, [$user]] = notifTenant('pref-fixed');

    $response = prefPut($tenant, $user, [['servicio_educativo', 'email', false], [$category, 'email', false]])->assertStatus(422);

    expect($response->json('errors')['preferences.1.category'][0]['code'])->toBe('core.notification.category_not_optional')
        ->and(notifInTenant($tenant, fn () => NotificationPreference::count()))->toBe(0);
})->with(['seguridad_cuenta', 'urgente', 'obligacion_contractual_legal']);

test('ADR-079 §4.7: la informativa o comercial no se puede activar sin consentimiento registrado y no se envía', function (): void {
    [$tenant, [$user]] = notifTenant('pref-commercial');

    $response = prefPut($tenant, $user, [['informativa_comercial', 'email', true]])->assertStatus(422);
    notifSend($tenant, [$user->id], 'prueba.comercial');

    expect($response->json('errors')['preferences.0.category'][0]['code'])->toBe('core.notification.category_not_optional')
        ->and(prefDeliveries($tenant))->toBe([['omitido', NotificationSkipReason::CategoriaNoPermitida->value]]);
});

test('api.md §1.1: canal desconocido o reservado es 422 channel_unknown', function (string $channel): void {
    [$tenant, [$user]] = notifTenant('pref-channel');

    $response = prefPut($tenant, $user, [['servicio_educativo', $channel, false]])->assertStatus(422);

    expect($response->json('errors')['preferences.0.channel'][0]['code'])->toBe('core.notification.channel_unknown');
})->with(['sms', 'paloma']);

test('RN-COM-05: urgente sale aunque el usuario y el centro tengan todo lo demás desactivado', function (): void {
    [$tenant, [$user]] = notifTenant('pref-urgent');
    prefPut($tenant, $user, [['servicio_educativo', 'email', false], ['administracion_plataforma', 'email', false]])->assertOk();

    notifSend($tenant, [$user->id], 'prueba.urgente');

    expect(prefDeliveries($tenant))->toBe([[NotificationDeliveryStatus::Pendiente->value, null]]);
});

test('ADR-038 §9.3 CA-COM-014 INV-003: el conjunto sustituye, admite devolver la matriz entera y queda auditado', function (): void {
    [$tenant, [$user]] = notifTenant('pref-audit');
    $audit = fn (string $event): array => FamUnitTestHelpers::audit($tenant, 'notification_preference', $event);

    prefPut($tenant, $user, [['servicio_educativo', 'email', false], ['seguridad_cuenta', 'email', true], ['informativa_comercial', 'push', false]])->assertOk();
    expect($audit('created'))->toHaveCount(1);

    prefPut($tenant, $user, [['servicio_educativo', 'email', false]])->assertOk();
    expect($audit('updated'))->toHaveCount(0);

    prefPut($tenant, $user, [['servicio_educativo', 'email', true]])->assertOk();
    $updated = $audit('updated');

    expect($updated)->toHaveCount(1)
        ->and($updated[0]->changes['enabled'])->toEqual(['from' => false, 'to' => true]);

    prefPut($tenant, $user, [])->assertOk();

    expect($audit('deleted'))->toHaveCount(1)
        ->and(prefMatrix($tenant, $user)['servicio_educativo|email']['source'])->toBe('producto');
});

test('CA-COM-012 INV-001: las preferencias y los valores de un centro no se ven ni se aplican en otro', function (): void {
    [$a, [$userA]] = notifTenant('pref-iso-a');
    [$b, [$userB]] = notifTenant('pref-iso-b');
    prefPut($a, $userA, [['servicio_educativo', 'email', false]])->assertOk();
    notifInTenant($a, static fn () => NotificationTenantDefault::query()->create(['category' => 'administracion_plataforma', 'channel' => 'email', 'enabled' => false]));

    $matrix = prefMatrix($b, $userB);
    notifSend($b, [$userB->id]);

    expect($matrix['servicio_educativo|email']['source'])->toBe('producto')
        ->and($matrix['administracion_plataforma|email']['source'])->toBe('producto')
        ->and(prefDeliveries($b))->toBe([['pendiente', null]])
        ->and(notifInTenant($b, fn () => NotificationPreference::count()))->toBe(0);

    prefPut($b, $userB, [])->assertOk();

    expect(notifInTenant($a, fn () => NotificationPreference::count()))->toBe(1);
});

test('INV-002: sin sesión, 401', function (): void {
    [$tenant] = notifTenant('pref-anon');

    test()->getJson(coreApiUrl($tenant->slug, '/me/notification-preferences'))->assertUnauthorized();
});
