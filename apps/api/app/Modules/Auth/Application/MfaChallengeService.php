<?php

namespace App\Modules\Auth\Application;

use App\Models\User;
use App\Modules\Auth\Domain\DestinationMasker;
use App\Modules\Auth\Domain\Events\RecoveryCodeUsed;
use App\Modules\Auth\Domain\IdentityProviderDirectory;
use App\Modules\Auth\Domain\LinkMethod;
use App\Modules\Auth\Domain\LoginMethod;
use App\Modules\Auth\Domain\MfaDeliveryCode;
use App\Modules\Auth\Domain\MfaMethod;
use App\Modules\Auth\Domain\MfaVerifier;
use App\Modules\Auth\Domain\Models\MfaChallenge;
use App\Modules\Auth\Domain\Models\MfaFactor;
use App\Modules\Auth\Domain\Models\MfaRecoveryCode;
use App\Modules\Auth\Infrastructure\Jobs\SendMfaChallengeCodeEmail;
use App\Modules\Auth\Infrastructure\Jobs\SendRecoveryCodeUsedEmail;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\Api\ApiException;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * funcional.md §C.4.4, §C.6. El paso 2 del login: abrir el desafío,
 * cambiar de método/reenviar (`§C.4.4.1`) y verificarlo. `session_id`
 * (RN-AUTH-53) es la única credencial — ningún método de esta clase acepta
 * el `public_id` del desafío como entrada.
 */
final class MfaChallengeService
{
    /**
     * REQ-AUTH-002 (1.4). `mfa_challenges` no gana columna (datos.md
     * §E.0: "ni un `purpose` ni un `origin`... no hay ningún camino de
     * código que lo lea" — hasta este paso). El desafío es el mismo
     * desafío tanto si lo abrió el login local como el federado
     * (RN-AUTH-94), pero `CA-AUTH-217` exige que el `login_attempts` que
     * se escribe al superarlo lleve `method = 'google'` cuando el origen
     * lo fue. Sin tocar el esquema, ese único dato transitorio vive en el
     * mismo sitio que el `state`/PKCE del propio flujo: el *payload* de
     * la sesión del servidor, consumido en el acto igual que el resto.
     */
    private const CHALLENGE_ORIGIN_SESSION_KEY = 'pge_mfa_challenge_origin';

    /**
     * REQ-AUTH-002 (1.4), funcional.md §E.4.2 paso 7b + paso 8.3: una
     * fusión automática candidata (correo verificado, sin vínculo) no se
     * escribe hasta que el login vaya a completarse de verdad — si hace
     * falta segundo factor, hasta que se supere. Mismo criterio que ya
     * usa `AuthenticatedSessionEstablisher`: nada se escribe antes de
     * confirmar que la sesión se crea.
     */
    private const PENDING_FEDERATED_LINK_SESSION_KEY = 'pge_oauth_pending_link';

    private const LOGIN_IDENTITY_SESSION_KEY = 'pge_federated_login_identity';

    public function __construct(
        private readonly MfaVerifier $totpVerifier,
        private readonly TenantSettingsReader $settings,
        private readonly TenantContext $tenantContext,
        private readonly LoginAttemptRecorder $attempts,
        private readonly AuthenticatedSessionEstablisher $establisher,
        private readonly UserIdentityLinkingService $identityLinking,
        private readonly IdentityProviderDirectory $identityProviders,
    ) {}

    /**
     * Vínculo con el que se entra, para anotar `last_login_at` al superar el segundo factor (#1095). Todo callback
     * federado lo sobrescribe (también con `null`) antes de abrir el desafío.
     */
    public function stashLoginIdentity(Request $request, ?int $identityId): void
    {
        $request->session()->put(self::LOGIN_IDENTITY_SESSION_KEY, $identityId);
    }

    /**
     * REQ-AUTH-002 (1.4). Deja constancia, en el mismo *payload* de
     * sesión que ya guarda `state`/PKCE, de que este desafío —si se
     * supera— debe fusionar la cuenta con la identidad de Google que lo
     * abrió. Lo llama `GoogleOAuthCallbackService` cuando la resolución
     * es la rama b (fusión) y hace falta segundo factor.
     */
    public function stashPendingFederatedLink(Request $request, User $user, string $subject, string $email, bool $emailVerified): void
    {
        $request->session()->put(self::PENDING_FEDERATED_LINK_SESSION_KEY, [
            'kind' => 'google_fusion',
            'user_id' => $user->id,
            'subject' => $subject,
            'email' => $email,
            'email_verified' => $emailVerified,
        ]);
    }

    /**
     * REQ-AUTH-004 (1.4b), `funcional.md §F.4.3.1` punto 6: el
     * equivalente institucional de `stashPendingFederatedLink()` — un
     * emparejamiento candidato no se escribe hasta que el segundo factor
     * se supere, mismo criterio que la fusión de Google.
     */
    public function stashPendingSsoMatch(Request $request, User $user, int $identityProviderId, string $subject, string $email, bool $emailVerified): void
    {
        $request->session()->put(self::PENDING_FEDERATED_LINK_SESSION_KEY, [
            'kind' => 'sso_match',
            'user_id' => $user->id,
            'identity_provider_id' => $identityProviderId,
            'subject' => $subject,
            'email' => $email,
            'email_verified' => $emailVerified,
        ]);
    }

    /**
     * `§C.4.4`, apertura del desafío (contraseña ya verificada por
     * `LoginService::attempt()`, `MfaPolicy::hasUsableFactor()` ya en
     * `true`). Llamado por `SessionController::store()`.
     *
     * @return array<string, mixed>
     */
    public function open(Request $request, User $user, LoginMethod $loginMethod = LoginMethod::Local): array
    {
        $request->session()->put(self::CHALLENGE_ORIGIN_SESSION_KEY, $loginMethod->value);

        $method = $this->pickMethod($user);
        $ttlMinutes = (int) config('auth-local.mfa.challenge_ttl_minutes');

        $attributes = [
            'user_id' => $user->id,
            'session_id' => $request->session()->getId(),
            'method' => $method,
            'expires_at' => now()->addMinutes($ttlMinutes),
            'ip_address' => $request->ip(),
        ];

        $code = null;
        $codeTtlMinutes = (int) config('auth-local.mfa.code_ttl_minutes');

        // §D.4.2: la apertura de un desafío que entrega algo cuenta como
        // su primera entrega.
        if ($method->requiresDelivery()) {
            $code = MfaDeliveryCode::generate();
            $attributes['code_hash'] = MfaDeliveryCode::hash($code);
            $attributes['code_expires_at'] = now()->addMinutes($codeTtlMinutes);
            $attributes['deliveries'] = 1;
        }

        // Un solo desafío vivo por sesión (datos.md §C.5): si en el mismo navegador quedó otro abandonado, se cierra.
        MfaChallenge::query()->where('session_id', $attributes['session_id'])->whereNull('consumed_at')->get()
            ->each(fn (MfaChallenge $previous) => $previous->update(['consumed_at' => now()]));

        $challenge = MfaChallenge::create($attributes);

        if ($code !== null) {
            $this->dispatchChallengeCodeEmail($user, $code, $codeTtlMinutes);
        }

        // §C.4.4 punto 4: pendiente de segundo factor, no cuenta ni pone
        // a cero el bloqueo (RN-AUTH-63). users.email ya se guarda
        // normalizado (LoginService::normalize() en el alta/login).
        $this->attempts->recordPendingSecondFactor($user->email, $user, $loginMethod);

        return $this->present($challenge, $user);
    }

    /**
     * `GET /auth/mfa-challenges`, `api.md §E.5b`, REQ-AUTH-002 (1.4).
     * Estrictamente de lectura: mismo criterio de búsqueda que
     * `changeMethod()`/`verify()` (por `session_id`, `RN-AUTH-53`), pero
     * no escribe nada — `present()` no muta el desafío. Es lo que la
     * distingue de `POST /auth/mfa-challenges`, que sí entrega
     * (`CA-AUTH-239`). Sirve tanto al *callback* federado (que no tiene
     * de dónde más leer el desafío que abrió, `RN-AUTH-93`) como al login
     * local, que recupera aquí lo que pierde al recargar `/entrar` a
     * mitad del segundo paso.
     *
     * @return array<string, mixed>
     *
     * @throws ApiException gone() (410)
     */
    public function current(Request $request): array
    {
        $challenge = $this->findLiveChallengeForSession($request);

        if ($challenge === null) {
            throw ApiException::gone();
        }

        return $this->present($challenge, $challenge->user);
    }

    /**
     * `POST /auth/mfa-challenges`, `§C.4.4.1`, `§D.4.3`. Cambia el método
     * en curso del desafío o reenvía el código (pedir el método en el que
     * ya se está **es** el reenvío). No reinicia intentos ni caducidad
     * (`RN-AUTH-54`); cambiar a `totp` no consume ninguna entrega
     * (`RN-AUTH-79`).
     *
     * @return array<string, mixed>
     *
     * @throws ApiException gone() (410), validation() (422), tooManyRequests() (429)
     */
    public function changeMethod(Request $request, MfaMethod $newMethod): array
    {
        $challenge = $this->findLiveChallengeForSession($request);

        if ($challenge === null) {
            throw ApiException::gone();
        }

        $user = $challenge->user;
        $usable = $this->usableMethods($user);

        if (! in_array($newMethod, $usable, true)) {
            throw ApiException::validation([
                'method' => [[
                    'code' => 'auth.validation.mfa_method_not_available',
                    'message' => __('auth.validation.mfa_method_not_available'),
                    'params' => [],
                ]],
            ]);
        }

        if (! $newMethod->requiresDelivery()) {
            // RN-AUTH-79: cambiar a totp no genera nada ni consume una
            // entrega; se limpian code_hash/code_expires_at porque el
            // CHECK del motor lo exige para method = 'totp'.
            $challenge->method = $newMethod;
            $challenge->code_hash = null;
            $challenge->code_expires_at = null;
            $challenge->save();

            return $this->present($challenge, $user);
        }

        $maxDeliveries = (int) config('auth-local.mfa.max_deliveries');

        // RN-AUTH-79: tope de entregas del desafío, distinto del límite de
        // tasa por sesión — este muere con el desafío, no a los 10 minutos.
        if ($challenge->deliveries >= $maxDeliveries) {
            $retryAfterSeconds = max(1, (int) now()->diffInSeconds($challenge->expires_at, absolute: false));

            throw ApiException::tooManyRequests($retryAfterSeconds);
        }

        $code = MfaDeliveryCode::generate();
        $codeTtlMinutes = (int) config('auth-local.mfa.code_ttl_minutes');

        $challenge->method = $newMethod;
        $challenge->code_hash = MfaDeliveryCode::hash($code);
        $challenge->code_expires_at = now()->addMinutes($codeTtlMinutes);
        $challenge->deliveries++;
        $challenge->save();

        $this->dispatchChallengeCodeEmail($user, $code, $codeTtlMinutes);

        return $this->present($challenge, $user);
    }

    /**
     * `POST /auth/mfa-verifications`, `§C.4.4` puntos 6-11. Devuelve el
     * mismo resultado que un login de un paso.
     *
     * @throws ApiException gone() (410), unauthenticated() (401)
     */
    public function verify(
        Request $request,
        ?string $code,
        ?string $recoveryCode,
        ?string $deviceCookieValue,
    ): AuthenticatedSessionResult {
        $challenge = $this->findLiveChallengeForSession($request);

        if ($challenge === null) {
            throw ApiException::gone();
        }

        // REQ-AUTH-002 (1.4)/REQ-AUTH-004 (1.4b): de un solo uso, igual
        // que el resto del payload transitorio de sesión — si el
        // desafío se abrió por el login local (o esta clave ya no está,
        // back-compat con una sesión anterior a 1.4), local por defecto.
        $originValue = $request->session()->pull(self::CHALLENGE_ORIGIN_SESSION_KEY);
        $loginMethod = match ($originValue) {
            LoginMethod::Google->value => LoginMethod::Google,
            LoginMethod::Sso->value => LoginMethod::Sso,
            default => LoginMethod::Local,
        };

        $user = $challenge->user;
        $normalizedEmail = $user->email;

        $recoveryRow = null;
        $validatedStep = null;
        $deliveryCodeValid = false;

        if ($recoveryCode !== null) {
            $recoveryRow = MfaRecoveryCode::query()
                ->where('user_id', $user->id)
                ->where('code_hash', MfaRecoveryCodeService::hash($recoveryCode))
                ->whereNull('used_at')
                ->first();
        } elseif ($code !== null && $challenge->method === MfaMethod::Totp) {
            $factor = $this->confirmedTotpFactor($user);

            if ($factor !== null) {
                $validatedStep = $this->totpVerifier->verify($factor->secret_encrypted, $code, $factor->last_used_step);
            }
        } elseif ($code !== null && $challenge->method->requiresDelivery()) {
            // RN-AUTH-78: comparación en tiempo constante; un código
            // caducado con el desafío vivo es indistinguible de uno
            // incorrecto — 401, no 410 (§D.1.1).
            $deliveryCodeValid = $challenge->code_hash !== null
                && hash_equals($challenge->code_hash, MfaDeliveryCode::hash($code))
                && $challenge->code_expires_at !== null
                && now()->lessThan($challenge->code_expires_at);
        }

        if ($recoveryRow === null && $validatedStep === null && ! $deliveryCodeValid) {
            $challenge->attempts++;
            $maxAttempts = (int) config('auth-local.mfa.max_attempts');

            if ($challenge->attempts >= $maxAttempts) {
                $challenge->consumed_at = now();
            }

            $challenge->save();

            // RN-AUTH-64: cuenta hacia el mismo bloqueo que una contraseña.
            $this->attempts->recordSecondFactorInvalid($normalizedEmail, $user, $loginMethod);

            throw ApiException::unauthenticated();
        }

        // RN-AUTH-57: el consumo del código de respaldo se escribe en la
        // MISMA transacción que crea la sesión — envolviendo también
        // AuthenticatedSessionEstablisher::establish(), no antes. Mismo
        // criterio para la fusión federada pendiente (REQ-AUTH-002, 1.4):
        // si el segundo factor falla, nada de esto se escribió nunca.
        return DB::transaction(function () use (
            $challenge, $recoveryRow, $validatedStep, $deliveryCodeValid, $user, $request, $normalizedEmail, $deviceCookieValue, $loginMethod,
        ): AuthenticatedSessionResult {
            $challenge->consumed_at = now();
            $challenge->save();

            $pendingLink = $request->session()->pull(self::PENDING_FEDERATED_LINK_SESSION_KEY);
            $identityId = $request->session()->pull(self::LOGIN_IDENTITY_SESSION_KEY);

            // El pendiente es de quien abrió aquel flujo: si en el mismo navegador supera el desafío otra cuenta, se descarta.
            if (($pendingLink['user_id'] ?? null) !== $user->id) {
                $pendingLink = null;
            }

            if (is_array($pendingLink) && ($pendingLink['kind'] ?? null) === 'sso_match') {
                $provider = $this->identityProviders->findById((int) ($pendingLink['identity_provider_id'] ?? 0));

                // Entre el arranque del flujo y la superación del
                // segundo factor el proveedor pudo desactivarse o
                // borrarse: no hay salida de resultado que corregir aquí
                // (la sesión ya se va a crear), así que simplemente no
                // se empareja — el titular sigue entrando con su
                // contraseña la próxima vez (RN-AUTH-96).
                if ($provider !== null) {
                    $identityId = $this->identityLinking->linkViaSso(
                        $user,
                        $provider,
                        (string) ($pendingLink['subject'] ?? ''),
                        (string) ($pendingLink['email'] ?? ''),
                        ($pendingLink['email_verified'] ?? false) === true,
                    )->id;
                }
            } elseif (is_array($pendingLink)) {
                $identityId = $this->identityLinking->link(
                    $user,
                    (string) ($pendingLink['subject'] ?? ''),
                    (string) ($pendingLink['email'] ?? ''),
                    ($pendingLink['email_verified'] ?? false) === true,
                    LinkMethod::FusionAutomatica,
                )->id;
            }

            // Un desafío local no toca vínculos aunque la sesión guarde uno de un intento federado anterior.
            if (in_array($loginMethod, [LoginMethod::Google, LoginMethod::Sso], true)) {
                $this->identityLinking->recordLogin($user, $identityId);
            }

            if ($recoveryRow !== null) {
                $recoveryRow->used_at = now();
                $recoveryRow->used_ip = $request->ip();
                $recoveryRow->save();
            } elseif ($deliveryCodeValid) {
                // §D.4.2: last_used_step no se toca en un factor de
                // entrega (el CHECK del motor lo reserva a totp) — solo
                // last_used_at.
                $factor = MfaFactor::query()
                    ->where('user_id', $user->id)
                    ->where('method', $challenge->method)
                    ->whereNotNull('confirmed_at')
                    ->first();

                $factor?->update(['last_used_at' => now()]);
            } else {
                $factor = $this->confirmedTotpFactor($user);
                $factor->last_used_step = $validatedStep;
                $factor->last_used_at = now();
                $factor->save();
            }

            $result = $this->establisher->establish($request, $user, $normalizedEmail, $deviceCookieValue, $loginMethod);

            if ($recoveryRow !== null) {
                event(new RecoveryCodeUsed($this->tenantContext->tenantId(), $user->public_id, $request->ip()));

                SendRecoveryCodeUsedEmail::dispatch(
                    recipientEmail: $user->email,
                    recipientGivenName: $user->person->given_name ?? '',
                    recipientLocale: $user->person->locale ?? 'es-ES',
                    tenantName: Tenant::query()->find($this->tenantContext->tenantId())->name ?? '',
                );
            }

            return $result;
        });
    }

    private function findLiveChallengeForSession(Request $request): ?MfaChallenge
    {
        // RN-AUTH-53: se busca SIEMPRE por (tenant_id, session_id) — la
        // RLS ya acota el tenant. Nunca por public_id.
        return MfaChallenge::query()
            ->where('session_id', $request->session()->getId())
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * §C.4.4 punto 2: preferido si lo hay; si no, el único; con varios,
     * TOTP gana.
     */
    private function pickMethod(User $user): MfaMethod
    {
        $factors = MfaFactor::query()
            ->where('user_id', $user->id)
            ->whereNotNull('confirmed_at')
            ->whereIn('method', $this->settings->mfaAllowedMethods())
            ->get();

        $preferred = $factors->firstWhere('is_preferred', true);

        if ($preferred !== null) {
            return $preferred->method;
        }

        $totp = $factors->firstWhere('method', MfaMethod::Totp);

        if ($totp !== null) {
            return $totp->method;
        }

        return $factors->first()->method;
    }

    /**
     * Orden estable (Totp, Email, Sms — declaración de MfaMethod), no el
     * orden de fila que devuelva la consulta: sin ORDER BY explícito,
     * PostgreSQL no lo garantiza, y CA-AUTH-156 exige `available_methods`
     * en un orden predecible.
     *
     * @return list<MfaMethod>
     */
    private function usableMethods(User $user): array
    {
        $priority = array_flip(array_column(MfaMethod::cases(), 'value'));

        return MfaFactor::query()
            ->where('user_id', $user->id)
            ->whereNotNull('confirmed_at')
            ->whereIn('method', $this->settings->mfaAllowedMethods())
            ->get()
            ->map(fn (MfaFactor $factor): MfaMethod => $factor->method)
            ->unique(fn (MfaMethod $method): string => $method->value)
            ->sortBy(fn (MfaMethod $method): int => $priority[$method->value])
            ->values()
            ->all();
    }

    private function confirmedTotpFactor(User $user): ?MfaFactor
    {
        return MfaFactor::query()
            ->where('user_id', $user->id)
            ->where('method', MfaMethod::Totp)
            ->whereNotNull('confirmed_at')
            ->first();
    }

    /**
     * `§D.4.2`. El destino es siempre `users.email` en el momento de
     * presentar (`RN-AUTH-77`) — nunca se persiste enmascarado.
     */
    private function dispatchChallengeCodeEmail(User $user, string $code, int $ttlMinutes): void
    {
        $tenant = Tenant::query()->find($this->tenantContext->tenantId());

        SendMfaChallengeCodeEmail::dispatch(
            recipientEmail: $user->email,
            recipientGivenName: $user->person->given_name ?? '',
            recipientLocale: $user->person->locale ?? 'es-ES',
            tenantName: $tenant->name ?? '',
            code: $code,
            ttlMinutes: $ttlMinutes,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MfaChallenge $challenge, User $user): array
    {
        $hasUnusedRecoveryCodes = MfaRecoveryCode::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->exists();

        $payload = [
            'public_id' => $challenge->public_id,
            'method' => $challenge->method->value,
            'available_methods' => array_map(
                fn (MfaMethod $method): string => $method->value,
                $this->usableMethods($user),
            ),
        ];

        // api.md §D.3: presente solo si el método en curso entrega algo —
        // un campo ausente no es un campo nulo (§D.6.2).
        if ($challenge->method->requiresDelivery()) {
            $payload['destination_masked'] = DestinationMasker::maskEmail($user->email);
        }

        $payload['expires_at'] = $challenge->expires_at->toISOString();
        $payload['has_unused_recovery_codes'] = $hasUnusedRecoveryCodes;

        return $payload;
    }
}
