<?php

namespace App\Modules\Backoffice\Application;

use App\Modules\Auth\Domain\MfaVerifier;
use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaFactor;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use App\Modules\Backoffice\Domain\Models\PlatformAdminSession;
use App\Modules\Backoffice\Domain\PlatformAdminSessionEndReason;
use App\Modules\Backoffice\Domain\PlatformAdminStatus;
use App\Modules\Backoffice\Http\Middleware\RequirePlatformReauthentication;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * REQ-BO-007, funcional.md §5.1, §5.2. Credenciales, segundo factor
 * obligatorio y reautenticación para operaciones sensibles.
 *
 * `RN-BO-05`: sin período de gracia y sin exención — `platform_admin_mfa_
 * factors` no tiene equivalente de `user_mfa_obligations`/
 * `user_mfa_exemptions`.
 *
 * Límite de tasa y bloqueo por intentos (funcional.md §5.1 punto 3):
 * `datos.md` no define una tabla de bloqueo propia para `platform_admins`
 * (a diferencia de `account_lockouts` en `REQ-AUTH-001`). Se implementa
 * con `RateLimiter` (contador propio, por correo normalizado + IP, sin
 * tabla nueva) en vez de una tabla — señalado explícitamente para que
 * `db-reviewer` confirme si el requisito exige más que esto.
 */
final class PlatformAuthenticationService
{
    private const DECOY_HASH = '$2y$12$k13rBy62WMZL2PB2dZz4zuPnzkLke4Pz1XRGyE21EtYNdYaV7Qhru';

    private const MAX_ATTEMPTS = 10;

    private const DECAY_SECONDS = 900;

    public function __construct(
        private readonly AdminActionLogRecorder $recorder,
        private readonly MfaVerifier $mfaVerifier,
    ) {}

    /**
     * POST /auth/session. Devuelve el admin si las credenciales son
     * válidas — la sesión completa NO se emite aquí: si tiene MFA
     * confirmado, el controlador abre un desafío; si no, RN-BO-05 lo
     * limita a las rutas de alta.
     */
    public function attempt(string $email, string $password, string $ip): PlatformAdmin
    {
        $key = "platform-login:{$ip}:".Str::lower($email);

        $this->countAttempt($key);

        $admin = PlatformAdmin::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->first();

        $hash = $admin === null ? self::DECOY_HASH : $admin->password;

        if (! Hash::check($password, $hash) || $admin === null) {
            $this->recorder->record(action: AdminActionLogAction::AccesoRechazado, context: ['motivo' => 'credenciales']);

            throw ApiException::unauthenticated();
        }

        if ($admin->status !== PlatformAdminStatus::Activo) {
            $this->recorder->record(action: AdminActionLogAction::AccesoRechazado, subjectPublicId: $admin->public_id, context: ['motivo' => 'suspendido']);

            throw ApiException::unauthenticated();
        }

        RateLimiter::clear($key);

        return $admin;
    }

    /**
     * Emite el desafío TOTP para un administrador con factor confirmado.
     * `challenge_hash` es el hash del identificador de la sesión HTTP en
     * curso: es lo que ata el desafío a ESTA sesión, sin exponer el
     * identificador en claro en la tabla (mismo papel que `session_id`
     * en `mfa_challenges` de tenant, aquí hasheado).
     */
    public function issueChallenge(PlatformAdmin $admin, string $sessionId): PlatformAdminMfaChallenge
    {
        PlatformAdminMfaChallenge::query()
            ->where('platform_admin_id', $admin->id)
            ->whereNull('consumed_at')
            ->delete();

        return PlatformAdminMfaChallenge::create([
            'platform_admin_id' => $admin->id,
            'challenge_hash' => hash('sha256', $sessionId),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
        ]);
    }

    /**
     * POST /auth/session/mfa. Resuelve el desafío y deja la sesión lista
     * para que el controlador la regenere y registre el acceso. Llega
     * exactamente uno de `$code` (TOTP) o `$recoveryCode` (lo garantiza
     * la petición).
     */
    public function resolveChallenge(string $sessionId, ?string $code, ?string $recoveryCode = null): PlatformAdmin
    {
        $challenge = PlatformAdminMfaChallenge::query()
            ->where('challenge_hash', hash('sha256', $sessionId))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($challenge === null) {
            throw ApiException::unauthenticated();
        }

        $admin = $challenge->admin;

        // Issue #969: suspendido o eliminado entre la contraseña y el factor.
        if ($admin === null || $admin->status !== PlatformAdminStatus::Activo) {
            throw ApiException::unauthenticated();
        }

        // Issue #952: el desafío se renueva con cada acceso (`attempts` vuelve a
        // 0), así que el tope real es por administrador. Acertar la contraseña
        // no lo limpia; solo acertar el segundo factor.
        $key = "platform-mfa:{$admin->id}";
        $this->countAttempt($key);

        // Issue #954: el intento del desafío se reclama con un UPDATE
        // condicional ANTES de verificar; leer y luego incrementar dejaba
        // pasar una ráfaga concurrente por encima del tope.
        $claimed = PlatformAdminMfaChallenge::query()
            ->whereKey($challenge->id)
            ->whereNull('consumed_at')
            ->where('attempts', '<', 5)
            ->increment('attempts');

        if ($claimed === 0) {
            throw ApiException::unauthenticated();
        }

        if (! $this->verifySecondFactor($admin, $code, $recoveryCode)) {
            $this->recorder->record(action: AdminActionLogAction::AccesoRechazado, subjectPublicId: $admin->public_id, context: ['motivo' => 'mfa']);

            throw ApiException::unauthenticated();
        }

        $consumed = PlatformAdminMfaChallenge::query()
            ->whereKey($challenge->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($consumed === 0) {
            throw ApiException::unauthenticated();
        }

        RateLimiter::clear($key);

        return $admin;
    }

    /**
     * Fila de negocio de la sesión (datos.md §2.7). Se escribe DENTRO de
     * la transacción de la petición, con el identificador que
     * `session()->getId()` ya conoce tras `regenerate()` — antes de que
     * el driver escriba `platform_sessions` al final de la petición
     * (ADR-047 §5.1, §2.7.1: por eso `session_id` no lleva FK).
     */
    public function registerSession(PlatformAdmin $admin, string $sessionId, ?string $ip, ?string $userAgent): PlatformAdminSession
    {
        $admin->forceFill(['last_login_at' => now()])->save();

        $session = PlatformAdminSession::create([
            'platform_admin_id' => $admin->id,
            'session_id' => $sessionId,
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'started_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->recorder->record(action: AdminActionLogAction::AccesoConcedido, subjectPublicId: $admin->public_id);

        return $session;
    }

    public function reauthenticate(PlatformAdmin $admin, string $password, ?string $code, ?string $recoveryCode = null): void
    {
        // Mismo límite que `attempt()`, por administrador: sin él, una sesión
        // robada permitiría probar contraseña y código sin tope.
        $key = "platform-reauth:{$admin->id}";

        $this->countAttempt($key);

        if (! Hash::check($password, $admin->password) || ! $this->verifySecondFactor($admin, $code, $recoveryCode)) {
            $this->recorder->record(action: AdminActionLogAction::AccesoRechazado, subjectPublicId: $admin->public_id, context: ['motivo' => 'reautenticacion']);

            throw ApiException::unauthenticated();
        }

        RateLimiter::clear($key);

        request()->session()->put(RequirePlatformReauthentication::SESSION_KEY, now());

        PlatformAdminSession::query()
            ->where('session_id', request()->session()->getId())
            ->update(['reauthenticated_at' => now()]);

        $this->recorder->record(action: AdminActionLogAction::ReautenticacionSuperada, subjectPublicId: $admin->public_id);
    }

    /**
     * Cuenta el intento ANTES de verificar y corta a partir del undécimo: con
     * «comprobar y luego contar», una ráfaga concurrente pasaba entera. Quien
     * acierta limpia la clave.
     */
    private function countAttempt(string $key): void
    {
        if (RateLimiter::hit($key, self::DECAY_SECONDS) > self::MAX_ATTEMPTS) {
            throw ApiException::tooManyRequests(RateLimiter::availableIn($key));
        }
    }

    /**
     * Segundo factor de un administrador con factor confirmado: código
     * TOTP (sin reutilizar el paso) o código de respaldo de un solo uso.
     */
    private function verifySecondFactor(PlatformAdmin $admin, ?string $code, ?string $recoveryCode): bool
    {
        $factor = PlatformAdminMfaFactor::query()
            ->where('platform_admin_id', $admin->id)
            ->whereNotNull('confirmed_at')
            ->first();

        if ($factor === null) {
            return false;
        }

        if ($recoveryCode !== null) {
            return $this->consumeRecoveryCode($admin, $recoveryCode);
        }

        $verifiedStep = $this->mfaVerifier->verify($factor->secret_encrypted, (string) $code, $factor->last_used_step);

        if ($verifiedStep === null) {
            return false;
        }

        // Issue #954: de dos peticiones simultáneas con el mismo código, solo
        // una avanza el paso usado.
        return PlatformAdminMfaFactor::query()
            ->whereKey($factor->id)
            ->where(fn ($query) => $query->whereNull('last_used_step')->orWhere('last_used_step', '<', $verifiedStep))
            ->update(['last_used_step' => $verifiedStep, 'last_used_at' => now()]) === 1;
    }

    /**
     * Consumo atómico: el `UPDATE` condicional sobre `used_at IS NULL`
     * hace que, de dos usos concurrentes del mismo código, solo uno gane.
     * Consumo y auditoría van en la misma transacción: sin rastro, el código
     * no se gasta. La auditoría no lleva el código ni su hash (`ADR-035`).
     */
    private function consumeRecoveryCode(PlatformAdmin $admin, string $recoveryCode): bool
    {
        return DB::connection('pgsql_platform')->transaction(function () use ($admin, $recoveryCode): bool {
            $consumed = PlatformAdminMfaRecoveryCode::query()
                ->where('platform_admin_id', $admin->id)
                ->where('code_hash', PlatformMfaEnrollmentService::hashRecoveryCode($recoveryCode))
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            if ($consumed === 0) {
                return false;
            }

            $remaining = PlatformAdminMfaRecoveryCode::query()
                ->where('platform_admin_id', $admin->id)
                ->whereNull('used_at')
                ->count();

            $this->recorder->record(action: AdminActionLogAction::AdminActualizado, subjectPublicId: $admin->public_id, reason: 'uso de código de respaldo', context: ['evento' => 'codigo_respaldo_usado', 'codigos_restantes' => $remaining]);

            return true;
        });
    }

    public function endSession(PlatformAdmin $admin, string $sessionId): void
    {
        PlatformAdminSession::query()
            ->where('platform_admin_id', $admin->id)
            ->where('session_id', $sessionId)
            ->whereNull('ended_at')
            ->get()
            ->each(fn (PlatformAdminSession $session) => $session->close(PlatformAdminSessionEndReason::CierreUsuario));

        $this->recorder->record(action: AdminActionLogAction::SesionCerrada, subjectPublicId: $admin->public_id);
    }
}
