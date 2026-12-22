<?php

use App\Modules\Backoffice\Domain\PlatformCapability;
use App\Modules\Backoffice\Domain\PlatformCapabilityMap;
use App\Modules\Backoffice\Domain\PlatformRole;
use Illuminate\Support\Facades\DB;

// REQ-BO-007, interfaz.md §1.3 H-1, OPEN-BO-UI-02 A: GET /me devuelve las capacidades del portador.

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_factors', 'platform_admin_roles', 'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

test('REQ-BO-007: GET /me devuelve las capacidades de cada rol según el mapa único', function (string $role): void {
    boAllowCurrentTestIp();
    [$admin] = boCreateEnrolledAdmin($role);

    $response = $this->actingAs($admin, 'platform')->getJson('http://'.boPlatformHost().'/api/platform/v1/me');

    $expected = array_values(array_map(
        fn (PlatformCapability $capability): string => $capability->value,
        array_filter(PlatformCapability::cases(), fn (PlatformCapability $capability): bool => PlatformCapabilityMap::grants([PlatformRole::from($role)], $capability)),
    ));

    $response->assertOk()->assertJsonPath('capabilities', $expected);
})->with(['soporte', 'operaciones', 'comercial', 'superadministrador']);

test('REQ-BO-007: soporte no recibe capacidades de escritura de centros y superadministrador sí', function (): void {
    expect(PlatformCapabilityMap::capabilitiesFor([PlatformRole::Soporte]))
        ->toContain('tenant.leer')->not->toContain('tenant.crear');

    expect(PlatformCapabilityMap::capabilitiesFor([PlatformRole::Superadministrador]))->toContain('tenant.crear');
});

test('REQ-BO-007: con varios roles las capacidades son la unión sin repetidos', function (): void {
    $union = PlatformCapabilityMap::capabilitiesFor([PlatformRole::Comercial, PlatformRole::Soporte]);

    expect($union)->toContain('metrica.leer', 'salud.leer')
        ->and($union)->toBe(array_values(array_unique($union)));
});

test('REQ-BO-007: el detalle de otro administrador no expone capacidades', function (): void {
    boAllowCurrentTestIp();
    [$admin] = boCreateEnrolledAdmin('superadministrador');
    [$other] = boCreateEnrolledAdmin('soporte');

    $this->actingAs($admin, 'platform')->getJson('http://'.boPlatformHost().'/api/platform/v1/admins/'.$other->public_id)
        ->assertOk()->assertJsonMissingPath('capabilities');
});
