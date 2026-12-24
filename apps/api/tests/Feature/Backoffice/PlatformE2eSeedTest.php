<?php

use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminInvitation;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use App\Modules\Backoffice\Domain\Models\PlatformIpAllowlistEntry;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\E2ePlatformSeed;

// REQ-BO-007, interfaz.md §5.1, OPEN-BO-UI-04 A: semilla de plataforma solo para desarrollo y E2E.

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_challenges', 'platform_admin_mfa_recovery_codes', 'platform_admin_mfa_factors',
        'platform_admin_roles', 'platform_admin_invitations', 'platform_admins', 'platform_ip_allowlist', 'jobs', 'failed_jobs'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }

    DB::connection('pgsql_platform')->table('tenants')->delete();
    DB::connection('pgsql_owner')->table('feature_flags')->whereIn('key', E2ePlatformSeed::FEATURE_FLAGS)->delete();
});

test('REQ-BO-007: la semilla se niega fuera de local/testing', function (string $environment): void {
    expect(E2ePlatformSeed::refusalReason($environment, 'plataforma'))->not->toBeNull();

    $previous = app()->environment();
    app()->instance('env', $environment);

    try {
        expect(fn () => E2ePlatformSeed::setup())->toThrow(RuntimeException::class);
        expect(fn () => E2ePlatformSeed::teardown())->toThrow(RuntimeException::class);
    } finally {
        app()->instance('env', $previous);
    }

    expect(PlatformAdmin::query()->count())->toBe(0);
})->with(['staging', 'production']);

test('REQ-BO-007: la semilla solo admite las bases de desarrollo y de test, incluidas las de Pest en paralelo', function (): void {
    foreach (['plataforma', 'plataforma_test', 'plataforma_test_4'] as $database) {
        expect(E2ePlatformSeed::refusalReason('testing', $database))->toBeNull();
    }

    foreach (['plataforma_staging', 'plataforma_test_x', 'plataforma_1', "plataforma_test\n"] as $database) {
        expect(E2ePlatformSeed::refusalReason('testing', $database))->not->toBeNull();
    }
});

test('REQ-BO-007: el guion de la semilla aborta en staging y producción sin escribir nada', function (string $environment): void {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => $environment, 'E2E_ALLOW_DESTRUCTIVE' => '1', 'DB_DATABASE' => 'plataforma_test'])
        ->run([PHP_BINARY, 'tests/Support/e2e-real-platform.php', 'setup']);

    expect($result->exitCode())->toBe(2)
        ->and($result->errorOutput())->toContain('solo corre en local/testing')
        ->and($result->output())->not->toContain('totp_secret')
        ->and(PlatformAdmin::query()->count())->toBe(0);
})->with(['staging', 'production']);

test('REQ-BO-007: el guion exige E2E_ALLOW_DESTRUCTIVE', function (): void {
    $result = Process::path(base_path())
        ->env(['E2E_ALLOW_DESTRUCTIVE' => '0'])
        ->run([PHP_BINARY, 'tests/Support/e2e-real-platform.php', 'setup']);

    expect($result->exitCode())->toBe(2)->and($result->errorOutput())->toContain('E2E_ALLOW_DESTRUCTIVE');
});

test('REQ-BO-007: la semilla deja las cuentas, la invitación y la lista blanca, y es repetible', function (): void {
    E2ePlatformSeed::setup();
    $second = E2ePlatformSeed::setup();

    $roles = PlatformAdmin::query()->get()->map(fn (PlatformAdmin $admin): string => $admin->roles()[0]->value)->countBy()->all();

    expect(PlatformAdmin::query()->count())->toBe(16)
        ->and($roles)->toMatchArray(['superadministrador' => 7, 'soporte' => 3, 'operaciones' => 3, 'comercial' => 3])
        ->and(PlatformAdmin::query()->whereNull('mfa_enrolled_at')->count())->toBe(4)
        ->and(PlatformAdminInvitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->count())->toBe(1)
        ->and(PlatformIpAllowlistEntry::query()->count())->toBe(count(E2ePlatformSeed::DEFAULT_CIDRS))
        ->and($second['invitation']['token'])->toMatch('/^[0-9a-f]{64}$/')
        ->and($second['admins']['sinFactor']['totp_secret'])->toBeNull()
        ->and($second['recovery_codes']['operaciones'])->toHaveCount(2)
        ->and(PlatformAdminMfaRecoveryCode::query()->count())->toBe(2)
        ->and(DB::connection('pgsql_owner')->table('feature_flags')->whereIn('key', E2ePlatformSeed::FEATURE_FLAGS)
            ->whereNull('retired_at')->count())->toBe(count(E2ePlatformSeed::FEATURE_FLAGS));

    // Las credenciales devueltas sirven de verdad: superan el primer paso del acceso.
    $host = 'http://'.boPlatformHost().'/api/platform/v1';
    $soporte = $second['admins']['soporte'];

    $login = $this->postJson("{$host}/auth/session", ['email' => $soporte['email'], 'password' => $soporte['password']]);
    $login->assertOk()->assertJson(['mfa_required' => true]);

    E2ePlatformSeed::teardown();

    expect(PlatformAdmin::query()->count())->toBe(0)->and(PlatformIpAllowlistEntry::query()->count())->toBe(0)
        ->and(DB::connection('pgsql_owner')->table('feature_flags')->whereIn('key', E2ePlatformSeed::FEATURE_FLAGS)->count())->toBe(0);
});

test('REQ-BO-004: la semilla inserta un trabajo fallido solo en centros de los E2E y el teardown no deja filas', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'e2e-bo-fallido']);

    expect(fn () => E2ePlatformSeed::insertFailedJob('otro-centro'))->toThrow(RuntimeException::class);

    $uuid = E2ePlatformSeed::insertFailedJob('e2e-bo-fallido');
    $row = DB::connection('pgsql_platform')->table('failed_jobs')->where('uuid', $uuid)->first();

    expect(json_decode($row->payload, true)['tenant_id'])->toBe($tenant->id)
        ->and($row->queue)->toBe(E2ePlatformSeed::FAILED_JOB_QUEUE);

    E2ePlatformSeed::teardown();

    expect(DB::connection('pgsql_platform')->table('failed_jobs')->count())->toBe(0);
});
