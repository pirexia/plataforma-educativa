<?php

use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminSession;
use App\Modules\Backoffice\Domain\PlatformAdminStatus;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

// REQ-BO-007, issues #969 y #970: suspender o restablecer expulsa ya, y se puede actuar sobre otro superadministrador.

beforeEach(function (): void {
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1';
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_sessions', 'platform_admin_sessions', 'platform_admin_mfa_challenges', 'platform_admin_mfa_factors',
        'platform_admin_roles', 'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

/** Acceso completo por HTTP (contraseña y TOTP); devuelve la cookie de la sesión. */
function revocationLogin(PlatformAdmin $admin, string $secret): string
{
    resetSessionState();
    $base = 'http://'.boPlatformHost().'/api/platform/v1';

    $first = test()->postJson("{$base}/auth/session", ['email' => $admin->email, 'password' => 'contraseña-larga-de-prueba'])->assertOk();
    $second = withSessionCookie(sessionCookieValue($first))
        ->postJson("{$base}/auth/session/mfa", ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk();

    return sessionCookieValue($second);
}

test('REQ-BO-007 (#969, #970): suspender a otro superadministrador responde 200 y su sesión deja de valer', function (): void {
    [$actor, $actorSecret] = boCreateEnrolledAdmin();
    [$target, $targetSecret] = boCreateEnrolledAdmin();

    $cookie = revocationLogin($target, $targetSecret);
    withSessionCookie($cookie)->getJson("{$this->base}/me")->assertOk();

    $this->actingAs($actor, 'platform');
    boSensitiveClient($actor, $actorSecret)
        ->postJson("{$this->base}/admins/{$target->public_id}/status", ['status' => 'suspendido', 'reason' => 'comprometido'])
        ->assertOk();

    withSessionCookie($cookie)->getJson("{$this->base}/me")->assertStatus(401);
    expect(PlatformAdminSession::query()->where('platform_admin_id', $target->id)->whereNull('ended_at')->exists())->toBeFalse();
});

test('REQ-BO-007 (#969): un administrador ya suspendido no pasa aunque conserve la fila de su sesión', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin('soporte');
    $cookie = revocationLogin($admin, $secret);

    $admin->forceFill(['status' => PlatformAdminStatus::Suspendido])->save();

    withSessionCookie($cookie)->getJson("{$this->base}/me")->assertStatus(401);
});

test('REQ-BO-007 (#969): suspendido entre la contraseña y el segundo factor no abre sesión', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    resetSessionState();
    $first = $this->postJson("{$this->base}/auth/session", ['email' => $admin->email, 'password' => 'contraseña-larga-de-prueba'])->assertOk();

    $admin->forceFill(['status' => PlatformAdminStatus::Suspendido])->save();

    withSessionCookie(sessionCookieValue($first))
        ->postJson("{$this->base}/auth/session/mfa", ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertStatus(401);
});

test('REQ-BO-007 (#969): restablecer el MFA de otro administrador cierra su sesión', function (): void {
    [$actor, $actorSecret] = boCreateEnrolledAdmin();
    [$target, $targetSecret] = boCreateEnrolledAdmin('soporte');
    $cookie = revocationLogin($target, $targetSecret);

    $this->actingAs($actor, 'platform');
    boSensitiveClient($actor, $actorSecret)->deleteJson("{$this->base}/admins/{$target->public_id}/mfa")->assertSuccessful();

    withSessionCookie($cookie)->getJson("{$this->base}/me")->assertStatus(401);
});

test('REQ-BO-007 (#970, RN-BO-11): se puede degradar y eliminar a otro superadministrador', function (): void {
    [$actor, $actorSecret] = boCreateEnrolledAdmin();
    [$demoted] = boCreateEnrolledAdmin();
    [$removed] = boCreateEnrolledAdmin();

    $this->actingAs($actor, 'platform');
    $client = boSensitiveClient($actor, $actorSecret);

    $client->putJson("{$this->base}/admins/{$demoted->public_id}/roles", ['roles' => ['soporte'], 'reason' => 'cambio de puesto'])->assertSuccessful();
    $client->deleteJson("{$this->base}/admins/{$removed->public_id}", ['reason' => 'baja'])->assertSuccessful();

    expect(PlatformAdmin::query()->find($removed->id))->toBeNull();
});

test('REQ-BO-007 (#969, #972): la sesión del primer alta de MFA queda registrada y el restablecimiento la cierra', function (): void {
    [$actor, $actorSecret] = boCreateEnrolledAdmin();
    [$target] = boCreateEnrolledAdmin('soporte');
    $target->mfaFactors()->delete();
    $target->forceFill(['mfa_enrolled_at' => null])->save();

    resetSessionState();
    $login = $this->postJson("{$this->base}/auth/session", ['email' => $target->email, 'password' => 'contraseña-larga-de-prueba'])
        ->assertOk()->assertJson(['mfa_enrollment_required' => true]);
    $cookie = sessionCookieValue($login);

    $factor = withSessionCookie($cookie)->postJson("{$this->base}/mfa/factors")->assertCreated();
    parse_str((string) parse_url($factor->json('otpauth_uri'), PHP_URL_QUERY), $uri);
    $confirmed = withSessionCookie($cookie)->postJson(
        "{$this->base}/mfa/factors/{$factor->json('public_id')}/confirm",
        ['code' => (new Google2FA)->getCurrentOtp($uri['secret'])],
    )->assertOk();
    $full = sessionCookieValue($confirmed);

    // El identificador anterior ya no vale y el nuevo tiene acceso completo.
    withSessionCookie($cookie)->getJson("{$this->base}/me")->assertStatus(401);
    withSessionCookie($full)->getJson("{$this->base}/me")->assertOk();

    $this->actingAs($actor, 'platform');
    boSensitiveClient($actor, $actorSecret)->deleteJson("{$this->base}/admins/{$target->public_id}/mfa")->assertSuccessful();

    withSessionCookie($full)->getJson("{$this->base}/me")->assertStatus(401);
});
