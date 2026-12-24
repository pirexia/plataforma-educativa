<?php

use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;
use Tests\Support\FamUnitTestHelpers;

/**
 * REQ-CORE-007 (1.19a-2): `GET`/`PUT /notification-settings` y el remitente y
 * `Reply-To` del correo (`REQ-COM` `api.md §1.1`, `RN-COM-09`, `CA-COM-010`,
 * `-014`, `-017`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

function settingsGet(Tenant $tenant, object $user): TestResponse
{
    resetSessionState();

    return test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/notification-settings'));
}

/** @param array<string, mixed> $body */
function settingsPut(Tenant $tenant, object $user, array $body): TestResponse
{
    resetSessionState();

    return test()->actingAs($user)->putJson(coreApiUrl($tenant->slug, '/notification-settings'), $body);
}

test('api.md §1.1: el centro ve solo las categorías desactivables y sus remitentes vacíos', function (): void {
    [$tenant] = notifTenant('set-read');

    $data = settingsGet($tenant, notifAdmin($tenant))->assertOk()->json('data');

    expect($data['sender_name'])->toBeNull()
        ->and($data['reply_to'])->toBeNull()
        ->and($data['default_sender_name'])->toBe($tenant->name)
        ->and($data['defaults'])->toHaveCount(4)
        ->and($data['defaults'][0])->toBe(['category' => 'servicio_educativo', 'channel' => 'email', 'enabled' => true, 'source' => 'producto']);
});

test('CA-COM-014 INV-003 ADR-038 §9.2: guarda, deja rastro y un campo ausente no se toca; null vacía', function (): void {
    [$tenant] = notifTenant('set-write');
    $admin = notifAdmin($tenant);
    $off = ['category' => 'servicio_educativo', 'channel' => 'email', 'enabled' => false];

    $data = settingsPut($tenant, $admin, ['sender_name' => 'Colegio Ficticio', 'reply_to' => 'secretaria@example.com', 'defaults' => [$off]])
        ->assertOk()->json('data');

    expect($data['sender_name'])->toBe('Colegio Ficticio')
        ->and($data['reply_to'])->toBe('secretaria@example.com')
        ->and($data['defaults'][0])->toBe([...$off, 'source' => 'centro'])
        ->and(FamUnitTestHelpers::audit($tenant, 'notification_tenant_default', 'created'))->toHaveCount(1);

    $settingUpdates = collect(FamUnitTestHelpers::audit($tenant, 'tenant_setting', 'updated'));
    expect(json_encode($settingUpdates->last()->changes))->toContain('Colegio Ficticio')->not->toContain('secretaria@example.com');

    settingsPut($tenant, $admin, ['defaults' => [[...$off, 'enabled' => true]]])->assertOk();
    $updated = FamUnitTestHelpers::audit($tenant, 'notification_tenant_default', 'updated');
    expect($updated)->toHaveCount(1)
        ->and($updated[0]->changes['enabled'])->toEqual(['from' => false, 'to' => true]);

    $data = settingsPut($tenant, $admin, ['reply_to' => null])->assertOk()->json('data');
    expect($data['reply_to'])->toBeNull()
        ->and($data['sender_name'])->toBe('Colegio Ficticio')
        ->and($data['defaults'][0]['source'])->toBe('centro');

    settingsPut($tenant, $admin, ['defaults' => []])->assertOk();
    expect(notifInTenant($tenant, fn () => NotificationTenantDefault::count()))->toBe(0);
});

test('CA-COM-010: nombre visible o dirección no admisibles son 422 con su código y no se guarda nada', function (string $field, mixed $value): void {
    [$tenant] = notifTenant('set-invalid');

    $response = settingsPut($tenant, notifAdmin($tenant), [$field => $value])->assertStatus(422);

    expect($response->json('errors')[$field][0]['code'])->toBe("core.notification.{$field}_invalid")
        ->and(notifInTenant($tenant, fn () => TenantSetting::query()->sole()->only(['notification_sender_name', 'notification_reply_to'])))
        ->toBe(['notification_sender_name' => null, 'notification_reply_to' => null]);
})->with([
    'salto de línea' => ['sender_name', "Centro\nBcc: a"],
    'dirección' => ['sender_name', 'soporte@example.com'],
    'dominio' => ['sender_name', 'www.banco.es'],
    'solo símbolos de dirección' => ['sender_name', 'Centro <x>'],
    'sin arroba' => ['reply_to', 'secretaria'],
    'dos direcciones' => ['reply_to', 'a@example.com,b@example.com'],
    'cabecera' => ['reply_to', "a@example.com\r\nBcc: b@example.com"],
    'no texto' => ['reply_to', 7],
]);

test('CA-COM-017: el centro no puede desactivar una categoría fija', function (string $category): void {
    [$tenant] = notifTenant('set-fixed');

    $response = settingsPut($tenant, notifAdmin($tenant), ['defaults' => [['category' => $category, 'channel' => 'email', 'enabled' => false]]])
        ->assertStatus(422);

    expect($response->json('errors')['defaults.0.category'][0]['code'])->toBe('core.notification.category_not_optional')
        ->and(notifInTenant($tenant, fn () => NotificationTenantDefault::count()))->toBe(0);
})->with(['seguridad_cuenta', 'urgente', 'obligacion_contractual_legal']);

test('INV-002: sin permiso 403; leer no permite escribir', function (): void {
    [$tenant] = notifTenant('set-perm');
    $admin = notifAdmin($tenant);
    $none = AcadApiHelpers::userWith($tenant, $admin, 'sinpermiso', ['usuario.leer']);
    $reader = AcadApiHelpers::userWith($tenant, $admin, 'lector', ['configuracion_avisos.leer']);

    settingsGet($tenant, $none)->assertForbidden();
    settingsPut($tenant, $none, ['reply_to' => null])->assertForbidden();
    settingsGet($tenant, $reader)->assertOk();
    settingsPut($tenant, $reader, ['reply_to' => null])->assertForbidden();
});

test('CA-COM-012 INV-001: los ajustes de un centro no aparecen en otro', function (): void {
    [$a] = notifTenant('set-iso-a');
    [$b] = notifTenant('set-iso-b');
    settingsPut($a, notifAdmin($a), ['reply_to' => 'a@example.com', 'defaults' => [['category' => 'servicio_educativo', 'channel' => 'email', 'enabled' => false]]])->assertOk();

    $data = settingsGet($b, notifAdmin($b))->assertOk()->json('data');

    expect($data['reply_to'])->toBeNull()
        ->and(array_column($data['defaults'], 'source'))->toBe(['producto', 'producto', 'producto', 'producto']);
});
