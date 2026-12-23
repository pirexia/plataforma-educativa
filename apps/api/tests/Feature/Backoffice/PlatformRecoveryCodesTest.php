<?php

use App\Modules\Backoffice\Application\PlatformMfaEnrollmentService;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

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

test('REQ-BO-007 (RN-BO-08): cada reautenticación fallida queda auditada, sin revelar el motivo exacto ni el código', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);
    $url = "{$this->base}/auth/reauthenticate";

    $client->postJson($url, ['password' => 'mala', 'code' => '000000'])->assertStatus(401);
    $client->postJson($url, ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'ZZZZZ00000'])->assertStatus(401);

    $entries = AdminActionLog::query()->where('action', 'acceso.rechazado')->where('subject_public_id', $admin->public_id)->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('context')->all())->each->toMatchArray(['motivo' => 'reautenticacion'])
        ->and(json_encode($entries->toArray()))->not->toContain('ZZZZZ00000')->not->toContain('mala');
});

test('REQ-BO-007 (RN-BO-08): la reautenticación se limita por administrador (429 con Retry-After) y el acierto limpia el contador', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    recoveryCodeFor($admin, 'QWERT12345');
    recoveryCodeFor($admin, 'ASDFG12345');
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);
    $url = "{$this->base}/auth/reauthenticate";
    $bad = ['password' => 'mala', 'code' => '000000'];

    foreach (range(1, 9) as $attempt) {
        $client->postJson($url, $bad)->assertStatus(401);
    }

    $client->postJson($url, ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'QWERT12345'])->assertNoContent();

    foreach (range(1, 10) as $attempt) {
        $client->postJson($url, $bad)->assertStatus(401);
    }

    $response = $client->postJson($url, ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'ASDFG12345']);

    $response->assertStatus(429);
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);
    expect(PlatformAdminMfaRecoveryCode::query()->where('platform_admin_id', $admin->id)->whereNull('used_at')->count())->toBe(1);
});

test('REQ-BO-007 (#952): 10 fallos de segundo factor repartidos entre varios accesos bloquean con 429, también con un desafío nuevo', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    $code = recoveryCodeFor($admin, 'QWERT12345');
    $url = "{$this->base}/auth/session/mfa";

    foreach (range(1, 2) as $login) {
        $cookie = openPlatformChallenge($admin);

        foreach (range(1, 5) as $attempt) {
            withSessionCookie($cookie)->postJson($url, ['recovery_code' => 'ZZZZZ00000'])->assertStatus(401);
        }
    }

    // La contraseña correcta no limpia el contador.
    $cookie = openPlatformChallenge($admin);
    $response = withSessionCookie($cookie)->postJson($url, ['code' => (new Google2FA)->getCurrentOtp($secret)]);

    $response->assertStatus(429);
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0);
    withSessionCookie($cookie)->postJson($url, ['recovery_code' => 'QWERT12345'])->assertStatus(429);
    expect($code->refresh()->used_at)->toBeNull();
});

test('REQ-BO-007 (#952): acertar el segundo factor reinicia la cuenta de fallos', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    recoveryCodeFor($admin, 'QWERT12345');
    $url = "{$this->base}/auth/session/mfa";

    $fail = function (int $times) use ($admin, $url): string {
        $cookie = openPlatformChallenge($admin);

        foreach (range(1, $times) as $attempt) {
            withSessionCookie($cookie)->postJson($url, ['recovery_code' => 'ZZZZZ00000'])->assertStatus(401);
        }

        return $cookie;
    };

    $fail(5);
    withSessionCookie($fail(4))->postJson($url, ['recovery_code' => 'QWERT12345'])->assertOk();
    $fail(5);
});

test('REQ-BO-007 (#931, INV-003): si la auditoría falla, el código de respaldo no se consume', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    $code = recoveryCodeFor($admin, 'QWERT12345');
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    AdminActionLog::creating(function (AdminActionLog $entry): void {
        if (($entry->context['evento'] ?? null) === 'codigo_respaldo_usado') {
            throw new RuntimeException('auditoría caída');
        }
    });

    $client->postJson("{$this->base}/auth/reauthenticate", ['password' => 'contraseña-larga-de-prueba', 'recovery_code' => 'QWERT12345'])
        ->assertStatus(500);

    expect($code->refresh()->used_at)->toBeNull();
});
