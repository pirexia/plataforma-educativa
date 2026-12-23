<?php

use App\Modules\Backoffice\Application\PlatformMfaEnrollmentService;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use Illuminate\Support\Facades\DB;

// REQ-BO-007, issue #931: códigos de respaldo de plataforma, de un solo uso, en el desafío MFA y en la reautenticación.

beforeEach(function (): void {
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1';
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_challenges', 'platform_admin_mfa_recovery_codes', 'platform_admin_mfa_factors',
        'platform_admin_roles', 'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

function recoveryCodeFor(PlatformAdmin $admin, string $plain): PlatformAdminMfaRecoveryCode
{
    return PlatformAdminMfaRecoveryCode::create([
        'platform_admin_id' => $admin->id,
        'code_hash' => PlatformMfaEnrollmentService::hashRecoveryCode($plain),
    ]);
}

/** Primer paso del acceso; devuelve la cookie de la sesión con el desafío abierto. */
function openPlatformChallenge(PlatformAdmin $admin): string
{
    resetSessionState();

    $response = test()->postJson('http://'.boPlatformHost().'/api/platform/v1/auth/session', [
        'email' => $admin->email,
        'password' => 'contraseña-larga-de-prueba',
    ])->assertOk();

    return sessionCookieValue($response);
}

test('REQ-BO-007 (#931): un código de respaldo completa el acceso una sola vez, normalizado, y queda auditado sin el código', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    recoveryCodeFor($admin, 'ABCDE12345');
    recoveryCodeFor($admin, 'FGHIJ67890');

    $cookie = openPlatformChallenge($admin);
    $response = withSessionCookie($cookie)->postJson("{$this->base}/auth/session/mfa", ['recovery_code' => ' abcde-123 45 ']);

    $response->assertOk();
    withSessionCookie(sessionCookieValue($response))->getJson("{$this->base}/me")->assertOk();

    $entry = AdminActionLog::query()->where('action', 'admin.actualizado')->firstOrFail();

    expect($entry->context)->toMatchArray(['evento' => 'codigo_respaldo_usado', 'codigos_restantes' => 1])
        ->and($entry->subject_public_id)->toBe($admin->public_id)
        ->and(json_encode($entry->getAttributes()))->not->toContain('ABCDE12345')
        ->and(json_encode($entry->getAttributes()))->not->toContain(hash('sha256', 'ABCDE12345'));

    // El mismo código no vale dos veces.
    $second = openPlatformChallenge($admin);
    withSessionCookie($second)->postJson("{$this->base}/auth/session/mfa", ['recovery_code' => 'ABCDE12345'])->assertStatus(401);

    expect(PlatformAdminMfaRecoveryCode::query()->where('platform_admin_id', $admin->id)->whereNull('used_at')->count())->toBe(1);
});

test('REQ-BO-007 (#931): un código incorrecto o de otro administrador cuenta como intento fallido y no se consume', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    [$other] = boCreateEnrolledAdmin('soporte');
    $foreign = recoveryCodeFor($other, 'ZZZZZ99999');

    $cookie = openPlatformChallenge($admin);
    withSessionCookie($cookie)->postJson("{$this->base}/auth/session/mfa", ['recovery_code' => 'ZZZZZ99999'])->assertStatus(401);

    expect($foreign->refresh()->used_at)->toBeNull()
        ->and(PlatformAdminMfaChallenge::query()->where('platform_admin_id', $admin->id)->value('attempts'))->toBe(1)
        ->and(AdminActionLog::query()->where('action', 'acceso.rechazado')->where('subject_public_id', $admin->public_id)->exists())->toBeTrue();
});

test('REQ-BO-007 (#931): exactamente uno de code o recovery_code', function (string $path, array $body): void {
    [$admin, $secret] = boCreateEnrolledAdmin();

    if ($path === 'auth/reauthenticate') {
        $this->actingAs($admin, 'platform');
        $client = boSensitiveClient($admin, $secret);
    } else {
        $client = withSessionCookie(openPlatformChallenge($admin));
    }

    $client->postJson("{$this->base}/{$path}", ['password' => 'contraseña-larga-de-prueba', ...$body])->assertStatus(422);
})->with(['auth/session/mfa', 'auth/reauthenticate'])->with([
    'ninguno' => [[]],
    'los dos' => [['code' => '123456', 'recovery_code' => 'ABCDE12345']],
]);

test('REQ-BO-007 (#931): la reautenticación admite un código de respaldo, de un solo uso y con la contraseña correcta', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    $code = recoveryCodeFor($admin, 'QWERT12345');
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);
    $url = "{$this->base}/auth/reauthenticate";

    $client->postJson($url, ['password' => 'mala', 'recovery_code' => 'QWERT12345'])->assertStatus(401);
    expect($code->refresh()->used_at)->toBeNull();

    $client->postJson($url, ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'qwert-12345'])->assertNoContent();
    expect($code->refresh()->used_at)->not->toBeNull();

    $client->postJson($url, ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'QWERT12345'])->assertStatus(401);
});
