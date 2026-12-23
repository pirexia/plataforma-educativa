<?php

use App\Modules\Backoffice\Domain\Models\PlatformIpAllowlistEntry;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

// REQ-BO-007, INV-003, issue #973: si el registro de auditoría falla, el cambio no queda.

beforeEach(function (): void {
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1';
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_factors', 'platform_admin_roles', 'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

function breakAdminActionLog(): void
{
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert into "admin_action_logs"')) {
            throw new RuntimeException('auditoría caída');
        }
    });
}

test('REQ-BO-007 (#973): editar un administrador y dar de alta o de baja una IP se deshacen si la auditoría falla', function (): void {
    [$actor, $secret] = boCreateEnrolledAdmin();
    [$target] = boCreateEnrolledAdmin('soporte');
    $entry = PlatformIpAllowlistEntry::create(['cidr' => '10.0.0.0/8', 'description' => 'oficina', 'enabled' => true]);
    $this->actingAs($actor, 'platform');
    $client = boSensitiveClient($actor, $secret);
    breakAdminActionLog();

    $client->patchJson("{$this->base}/admins/{$target->public_id}", ['name' => 'Otro nombre', 'locale' => 'es-ES'])->assertStatus(500);
    $client->postJson("{$this->base}/ip-allowlist", ['cidr' => '192.0.2.0/24', 'description' => 'nueva'])->assertStatus(500);
    $client->deleteJson("{$this->base}/ip-allowlist/{$entry->public_id}")->assertStatus(500);

    expect($target->refresh()->name)->toBe('Admin de prueba')
        ->and(PlatformIpAllowlistEntry::query()->where('cidr', '192.0.2.0/24')->exists())->toBeFalse()
        ->and(PlatformIpAllowlistEntry::query()->whereKey($entry->id)->exists())->toBeTrue();
});

test('REQ-BO-007 (#987): los comandos bo:allow-ip y bo:reset-mfa se deshacen si la auditoría falla', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    breakAdminActionLog();

    expect(fn () => $this->artisan('bo:allow-ip', ['cidr' => '192.0.2.0/24', '--description' => 'x'])->run())->toThrow(RuntimeException::class)
        ->and(fn () => $this->artisan('bo:reset-mfa', ['email' => $admin->email])->run())->toThrow(RuntimeException::class)
        ->and(PlatformIpAllowlistEntry::query()->where('cidr', '192.0.2.0/24')->exists())->toBeFalse()
        ->and($admin->mfaFactors()->count())->toBe(1);
});
