<?php

use App\Modules\Auth\Domain\MfaVerifier;
use App\Modules\Backoffice\Application\PlatformAuthenticationService;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

// REQ-BO-007, issues #954 y #961: el consumo del segundo factor y el límite de intentos aguantan peticiones simultáneas.

beforeEach(function (): void {
    boAllowCurrentTestIp();
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_challenges', 'platform_admin_mfa_factors', 'platform_admin_roles', 'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

test('REQ-BO-007 (#954): el mismo paso TOTP no se consume dos veces aunque el verificador lo dé por bueno', function (): void {
    [$admin] = boCreateEnrolledAdmin();

    // Simula la carrera: la segunda petición verificó contra el paso anterior, antes de que la primera lo guardara.
    $this->mock(MfaVerifier::class)->shouldReceive('verify')->andReturn(PHP_INT_MAX - 1);
    $service = app(PlatformAuthenticationService::class);

    $request = request();
    $request->setLaravelSession(app('session.store'));
    $service->reauthenticate($admin, 'contraseña-larga-de-prueba', '000000');

    expect(fn () => $service->reauthenticate($admin, 'contraseña-larga-de-prueba', '000000'))->toThrow(ApiException::class);
});

test('REQ-BO-007 (#961): el intento de contraseña se cuenta antes de verificarla', function (): void {
    $key = 'platform-login:192.0.2.1:nadie@example.com';
    RateLimiter::clear($key);
    $during = null;
    Hash::shouldReceive('check')->once()->andReturnUsing(function () use ($key, &$during): bool {
        $during = (int) RateLimiter::attempts($key);

        return false;
    });

    expect(fn () => app(PlatformAuthenticationService::class)->attempt('nadie@example.com', 'x', '192.0.2.1'))->toThrow(ApiException::class)
        ->and($during)->toBe(1);
});

test('REQ-BO-007 (#954): el intento del desafío se reclama antes de verificar y un desafío consumido por otra petición no abre sesión', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    $service = app(PlatformAuthenticationService::class);
    $service->issueChallenge($admin, 'sesion-de-prueba');
    $during = null;

    // Mientras se verifica el código, «otra petición» consume el mismo desafío.
    $this->mock(MfaVerifier::class)->shouldReceive('verify')->andReturnUsing(function () use ($admin, &$during): int {
        $challenges = PlatformAdminMfaChallenge::query()->where('platform_admin_id', $admin->id);
        $during = (clone $challenges)->value('attempts');
        $challenges->update(['consumed_at' => now()]);

        return PHP_INT_MAX - 1;
    });
    $service = app()->make(PlatformAuthenticationService::class);

    expect(fn () => $service->resolveChallenge('sesion-de-prueba', '000000'))->toThrow(ApiException::class)
        ->and($during)->toBe(1);
});
