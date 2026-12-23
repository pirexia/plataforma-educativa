<?php

use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\AdminActionLogActorType;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformIpAllowlistEntry;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Str;

/**
 * REQ-BO-007 (1.6f-d, `interfaz.md §1.1` P-60 a P-62, `OPEN-BO-UI-06` A):
 * entradas que hasta ahora llegaban al motor y devolvían `500`
 * (`INV-010`, ADR-029).
 */
afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');
    DB::connection('pgsql_platform')->table('platform_admin_sessions')->delete();
    DB::connection('pgsql_platform')->table('platform_admin_mfa_factors')->delete();
    DB::connection('pgsql_platform')->table('platform_admin_roles')->delete();
    DB::connection('pgsql_platform')->table('platform_admin_invitations')->delete();
    DB::connection('pgsql_platform')->table('platform_admins')->delete();
    DB::connection('pgsql_platform')->table('platform_ip_allowlist')->delete();
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function ivAdmin(): PlatformAdmin
{
    boAllowCurrentTestIp();
    [$admin] = boCreateEnrolledAdmin();

    return $admin;
}

function ivUrl(string $path): string
{
    return 'http://'.boPlatformHost().'/api/platform/v1'.$path;
}

function ivLog(PlatformAdmin $actor, ?Tenant $tenant, AdminActionLogAction $action): AdminActionLog
{
    return AdminActionLog::create([
        'public_id' => (string) Str::ulid(),
        'occurred_at' => now(),
        'actor_type' => AdminActionLogActorType::PlatformAdmin,
        'actor_platform_admin_id' => $actor->id,
        'affected_tenant_id' => $tenant?->id,
        'action' => $action,
        'subject_type' => 'platform_admin',
        'subject_public_id' => $actor->public_id,
        'reason' => 'semilla de test',
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'request_id' => (string) Str::ulid(),
    ]);
}

test('REQ-BO-007, ADR-029: el registro de acciones filtra por public_id de actor y de centro', function (): void {
    $admin = ivAdmin();
    [$other] = boCreateEnrolledAdmin();
    $tenant = Tenant::factory()->create();
    ivLog($admin, $tenant, AdminActionLogAction::AdminActualizado);
    ivLog($other, null, AdminActionLogAction::AdminCreado);

    $this->actingAs($admin, 'platform');

    $byActor = $this->getJson(ivUrl('/admin-action-logs?actor_platform_admin_id='.$other->public_id));
    $byActor->assertOk();
    expect($byActor->json('data'))->toHaveCount(1)
        ->and($byActor->json('data.0.action'))->toBe('admin.creado');

    $byTenant = $this->getJson(ivUrl('/admin-action-logs?affected_tenant_id='.$tenant->public_id));
    $byTenant->assertOk();
    expect($byTenant->json('data'))->toHaveCount(1)
        ->and($byTenant->json('data.0.action'))->toBe('admin.actualizado');

    $forTenant = $this->getJson(ivUrl("/tenants/{$tenant->public_id}/admin-action-logs"));
    $forTenant->assertOk();
    expect($forTenant->json('data'))->toHaveCount(1);
});

test('REQ-BO-007: un actor dado de baja sigue siendo filtrable en el registro', function (): void {
    $admin = ivAdmin();
    [$other] = boCreateEnrolledAdmin();
    ivLog($other, null, AdminActionLogAction::AdminCreado);
    $other->delete();

    $this->actingAs($admin, 'platform');

    $response = $this->getJson(ivUrl('/admin-action-logs?actor_platform_admin_id='.$other->public_id));
    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

test('REQ-BO-007, #1028: el registro sigue nombrando al actor y al centro dados de baja', function (): void {
    $admin = ivAdmin();
    [$other] = boCreateEnrolledAdmin();
    $tenant = Tenant::factory()->create();
    ivLog($other, $tenant, AdminActionLogAction::AdminCreado);
    $other->delete();
    $tenant->delete();

    $this->actingAs($admin, 'platform');

    $response = $this->getJson(ivUrl('/admin-action-logs?actor_platform_admin_id='.$other->public_id));
    $response->assertOk();
    expect($response->json('data.0.actor_platform_admin_public_id'))->toBe($other->public_id)
        ->and($response->json('data.0.affected_tenant_public_id'))->toBe($tenant->public_id);
});

test('REQ-BO-007, api.md §3.3: un filtro conocido con valor inválido es 422', function (string $query, string $field): void {
    $this->actingAs(ivAdmin(), 'platform');

    $this->getJson(ivUrl('/admin-action-logs?'.$query))
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'actor con clave interna' => ['actor_platform_admin_id=1', 'actor_platform_admin_id'],
    'actor inexistente' => ['actor_platform_admin_id=01ARZ3NDEKTSV4RRFFQ69G5FAV', 'actor_platform_admin_id'],
    'centro que no es public_id' => ['affected_tenant_id=abc', 'affected_tenant_id'],
    'centro inexistente' => ['affected_tenant_id=01ARZ3NDEKTSV4RRFFQ69G5FAV', 'affected_tenant_id'],
    'acción desconocida' => ['action=no.existe', 'action'],
    'una acción buena y otra no' => ['action=admin.creado,no.existe', 'action'],
    'fecha mal formada' => ['occurred_at_from=ayer-por-la-tarde', 'occurred_at_from'],
    'fecha relativa' => ['occurred_at_to=next%20monday', 'occurred_at_to'],
    'filtro como lista' => ['action[]=admin.creado', 'action'],
]);

test('REQ-BO-007: el filtro de fecha final con T23:59:59 incluye el día elegido', function (): void {
    $admin = ivAdmin();
    ivLog($admin, null, AdminActionLogAction::AdminCreado);
    $this->actingAs($admin, 'platform');
    $today = now()->toDateString();

    $response = $this->getJson(ivUrl("/admin-action-logs?occurred_at_from={$today}&occurred_at_to={$today}T23:59:59&action=admin.creado"));
    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

test('REQ-BO-007, INV-010: dar de alta un correo ya usado es 422 en el campo email', function (): void {
    $admin = ivAdmin();
    [$other] = boCreateEnrolledAdmin();
    [, $secret] = [null, $admin->mfaFactors()->first()->secret_encrypted];

    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    $response = $client->postJson(ivUrl('/admins'), [
        'email' => strtoupper($other->email),
        'name' => 'Duplicado',
        'locale' => 'es-ES',
        'role' => 'soporte',
    ]);

    $response->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
    expect(PlatformAdmin::query()->count())->toBe(2);
});

test('REQ-BO-007, INV-010: un CIDR inválido es 422 en el campo cidr', function (string $cidr): void {
    $admin = ivAdmin();
    $secret = $admin->mfaFactors()->first()->secret_encrypted;
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    $client->postJson(ivUrl('/ip-allowlist'), ['cidr' => $cidr, 'description' => 'Prueba'])
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['cidr']]);

    expect(PlatformIpAllowlistEntry::query()->count())->toBe(1);
})->with([
    'texto' => ['no-es-una-ip'],
    'prefijo fuera de rango' => ['192.0.2.0/33'],
    'bits de host' => ['192.0.2.1/24'],
    'octeto fuera de rango' => ['300.0.2.0/24'],
]);

test('REQ-BO-007: una IP suelta, un rango IPv4 y uno IPv6 válidos se aceptan', function (string $cidr): void {
    $admin = ivAdmin();
    $secret = $admin->mfaFactors()->first()->secret_encrypted;
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    $client->postJson(ivUrl('/ip-allowlist'), ['cidr' => $cidr, 'description' => 'Prueba'])->assertCreated();
})->with([
    'ip' => ['203.0.113.9'],
    'ipv4' => ['203.0.113.0/24'],
    'ipv6' => ['2001:db8::/32'],
]);
