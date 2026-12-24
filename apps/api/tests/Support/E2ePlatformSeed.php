<?php

namespace Tests\Support;

use App\Modules\Backoffice\Application\AdminActionLogRecorder;
use App\Modules\Backoffice\Application\PlatformMfaEnrollmentService;
use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminInvitation;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaFactor;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use App\Modules\Backoffice\Domain\Models\PlatformAdminRole;
use App\Modules\Backoffice\Domain\Models\PlatformIpAllowlistEntry;
use App\Modules\Backoffice\Domain\PlatformAdminStatus;
use App\Modules\Backoffice\Domain\PlatformRole;
use App\Support\FeatureFlags\FeatureFlagCatalogInvalidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

/**
 * `REQ-BO-007`, `interfaz.md §5.1`, `OPEN-BO-UI-04` A: semilla de plataforma **solo** para desarrollo y E2E. Sin ella no hay
 * E2E real posible (con la lista blanca vacía, `RN-BO-07` deniega todo). Crea superadministradores (uno de ellos dado de alta por otro, `RN-BO-112`), cuentas de cada rol
 * restante, algunas sin segundo factor, una invitación pendiente y la lista blanca del origen. Contraseñas, secretos TOTP y token se
 * generan en cada ejecución (nada en Git) y se devuelven a quien la llama. Es repetible: restablece las cuentas que ya existan.
 *
 * Nunca en staging ni en producción: `refusalReason()` exige entorno `local`/`testing` y base `plataforma`/`plataforma_test`
 * (mismo criterio que `tests/Support/e2e-real-tenant.php`), y `tests/` no viaja en la imagen de producción.
 */
final class E2ePlatformSeed
{
    public const ALLOWLIST_DESCRIPTION = 'E2E backoffice (datos sintéticos)';

    /** Loopback y redes privadas: el origen que ve la API en desarrollo (host, red de compose o Podman). */
    public const DEFAULT_CIDRS = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

    /** Cola que ningún worker consume: el reintento deja el trabajo en `jobs` y no vuelve a fallar (E2E determinista). */
    public const FAILED_JOB_QUEUE = 'e2e-bo-sin-worker';

    /**
     * `CA-BOUI-040` a `-042` (`REQ-BO-005`): ningún módulo declara *flags* todavía (`RN-BO-34`), así que los E2E siembran dos
     * sintéticos. `platform:sync-registry` los retiraría (no los declara nadie): se ejecuta antes de la suite, nunca durante, y
     * cada `setup` los deja otra vez activos y sin reglas.
     */
    public const FEATURE_FLAGS = ['e2e.bo_alfa', 'e2e.bo_beta', 'e2e.bo_gamma'];

    /** clave => [correo, rol, con segundo factor, con contraseña] */
    public const ACCOUNTS = [
        'superadmin' => ['e2e-bo-superadmin@example.com', PlatformRole::Superadministrador, true, true],
        'superadmin2' => ['e2e-bo-superadmin2@example.com', PlatformRole::Superadministrador, true, true],
        // Issue #971: dada de alta por `superadmin`, así que no puede aprobar sus solicitudes (RN-BO-112).
        'derivado' => ['e2e-bo-derivado@example.com', PlatformRole::Superadministrador, true, true],
        'soporte' => ['e2e-bo-soporte@example.com', PlatformRole::Soporte, true, true],
        'operaciones' => ['e2e-bo-operaciones@example.com', PlatformRole::Operaciones, true, true],
        'comercial' => ['e2e-bo-comercial@example.com', PlatformRole::Comercial, true, true],
        'sinFactor' => ['e2e-bo-sinfactor@example.com', PlatformRole::Operaciones, false, true],
        'invitado' => ['e2e-bo-invitado@example.com', PlatformRole::Comercial, false, false],
        // CA-BOUI-009: alta de factor (códigos de respaldo) y reautenticación en el mismo test.
        'sinFactorStorage' => ['e2e-bo-sinfactor-almacen@example.com', PlatformRole::Superadministrador, false, true],
        // Issue #952: cuenta que un E2E deja bloqueada por fallos de segundo factor; ningún otro spec la usa.
        'bloqueo' => ['e2e-bo-bloqueo@example.com', PlatformRole::Comercial, true, true],
        // Issues #969, #970 y #972: cuentas que `bo-admin-revocation` suspende, degrada, elimina o restablece; ningún otro spec las usa.
        'revocaActor' => ['e2e-bo-revoca-actor@example.com', PlatformRole::Superadministrador, true, true],
        'revocaSoporte' => ['e2e-bo-revoca-soporte@example.com', PlatformRole::Soporte, true, true],
        'revocaMfa' => ['e2e-bo-revoca-mfa@example.com', PlatformRole::Soporte, true, true],
        'revocaSuper' => ['e2e-bo-revoca-super@example.com', PlatformRole::Superadministrador, true, true],
        'revocaBaja' => ['e2e-bo-revoca-baja@example.com', PlatformRole::Superadministrador, true, true],
        'revocaAlta' => ['e2e-bo-revoca-alta@example.com', PlatformRole::Operaciones, false, true],
    ];

    public static function refusalReason(string $environment, string $database): ?string
    {
        if (! in_array($environment, ['local', 'testing'], true)) {
            return "entorno «{$environment}»: la semilla de plataforma solo corre en local/testing";
        }

        // `plataforma_test_N`: las bases que crea Pest en paralelo (una por proceso).
        if ($database !== 'plataforma' && preg_match('/^plataforma_test(_\d+)?$/D', $database) !== 1) {
            return "base «{$database}»: se esperaba plataforma/plataforma_test";
        }

        return null;
    }

    private static function guard(): void
    {
        $database = DB::connection('pgsql_platform')->selectOne('select current_database() as name')->name;
        $reason = self::refusalReason((string) app()->environment(), $database);

        if ($reason !== null) {
            throw new RuntimeException("Semilla de plataforma rechazada, {$reason}.");
        }
    }

    /**
     * @param  list<string>  $cidrs
     * @return array{admins: array<string, array<string, ?string>>, recovery_codes: array<string, list<string>>, invitation: array{email: string, token: string, path: string}}
     */
    public static function setup(array $cidrs = self::DEFAULT_CIDRS): array
    {
        self::guard();
        self::resetFeatureFlags();

        return DB::connection('pgsql_platform')->transaction(function () use ($cidrs): array {
            $admins = [];
            $token = bin2hex(random_bytes(32));
            $recoveryCodes = [];

            foreach (self::ACCOUNTS as $key => [$email, $role, $factor, $withPassword]) {
                $password = 'E2e-'.Str::random(24);
                $secret = $factor ? (new Google2FA)->generateSecretKey() : null;

                $admin = PlatformAdmin::withTrashed()->where('email', $email)->first() ?? new PlatformAdmin;
                $admin->forceFill([
                    'email' => $email,
                    'name' => "E2E {$key}",
                    'password' => $password,
                    'status' => PlatformAdminStatus::Activo,
                    'locale' => 'es-ES',
                    'password_changed_at' => now(),
                    'mfa_enrolled_at' => $factor ? now() : null,
                    'deleted_at' => null,
                ])->save();

                // Los límites de segundo factor viven en la caché, no en la base: sin esto la semilla no sería repetible.
                RateLimiter::clear("platform-mfa:{$admin->id}");
                RateLimiter::clear("platform-reauth:{$admin->id}");

                PlatformAdminRole::withTrashed()->where('platform_admin_id', $admin->id)->forceDelete();
                PlatformAdminMfaFactor::withTrashed()->where('platform_admin_id', $admin->id)->forceDelete();
                PlatformAdminMfaRecoveryCode::query()->where('platform_admin_id', $admin->id)->delete();
                PlatformAdminMfaChallenge::query()->where('platform_admin_id', $admin->id)->delete();
                PlatformAdminInvitation::query()->where('platform_admin_id', $admin->id)->delete();

                PlatformAdminRole::create(['platform_admin_id' => $admin->id, 'role' => $role]);

                if ($secret !== null) {
                    PlatformAdminMfaFactor::create([
                        'platform_admin_id' => $admin->id,
                        'type' => 'totp',
                        'secret_encrypted' => $secret,
                        'confirmed_at' => now(),
                    ]);
                }

                // Issue #931: códigos de respaldo conocidos por el E2E de acceso (dos, de un solo uso).
                if ($key === 'operaciones') {
                    foreach (range(1, 2) as $ignored) {
                        $code = Str::upper(Str::random(10));
                        $recoveryCodes[$key][] = $code;

                        PlatformAdminMfaRecoveryCode::create([
                            'platform_admin_id' => $admin->id,
                            'code_hash' => PlatformMfaEnrollmentService::hashRecoveryCode($code),
                        ]);
                    }
                }

                if ($key === 'invitado') {
                    PlatformAdminInvitation::create([
                        'platform_admin_id' => $admin->id,
                        'token_hash' => hash('sha256', $token),
                        'expires_at' => now()->addDays(7),
                    ]);
                }

                $admins[$key] = [
                    'email' => $email,
                    'password' => $withPassword ? $password : null,
                    'totp_secret' => $secret,
                ];
            }

            // RN-BO-112: el vínculo que deja el alta por la API, con `superadmin` como autor.
            Auth::guard('platform')->setUser(PlatformAdmin::query()->where('email', self::ACCOUNTS['superadmin'][0])->firstOrFail());
            app(AdminActionLogRecorder::class)->record(
                action: AdminActionLogAction::AdminCreado,
                subjectPublicId: PlatformAdmin::query()->where('email', self::ACCOUNTS['derivado'][0])->firstOrFail()->public_id,
                reason: 'alta sintética de E2E',
            );
            Auth::guard('platform')->forgetUser();

            foreach ($cidrs as $cidr) {
                $exists = PlatformIpAllowlistEntry::query()
                    ->where('description', self::ALLOWLIST_DESCRIPTION)
                    ->whereRaw('cidr = ?::cidr', [$cidr])
                    ->exists();

                if (! $exists) {
                    PlatformIpAllowlistEntry::create(['cidr' => $cidr, 'description' => self::ALLOWLIST_DESCRIPTION, 'enabled' => true]);
                }
            }

            return [
                'admins' => $admins,
                'recovery_codes' => $recoveryCodes,
                'invitation' => [
                    'email' => self::ACCOUNTS['invitado'][0],
                    'token' => $token,
                    'path' => "/activar/{$token}",
                ],
            ];
        });
    }

    /**
     * `CA-BOUI-035`: trabajo fallido sintético de un centro dado de alta por los E2E (no hay vía por API). Solo admite slugs
     * `e2e-bo-…`. `payload.tenant_id` es el identificador interno (`ADR-033 §8`). Devuelve su `uuid`.
     */
    public static function insertFailedJob(string $slug): string
    {
        self::guard();

        if (! str_starts_with($slug, 'e2e-bo-')) {
            throw new RuntimeException("Semilla de plataforma rechazada: «{$slug}» no es un centro de los E2E.");
        }

        $tenantId = DB::connection('pgsql_platform')->table('tenants')->where('slug', $slug)->whereNull('deleted_at')->value('id');

        if ($tenantId === null) {
            throw new RuntimeException("Semilla de plataforma: no existe el centro «{$slug}».");
        }

        $uuid = (string) Str::uuid();
        $name = 'App\\E2e\\TrabajoSintetico';

        DB::connection('pgsql_platform')->table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => self::FAILED_JOB_QUEUE,
            'payload' => json_encode([
                'uuid' => $uuid,
                'displayName' => $name,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 1,
                'data' => ['commandName' => $name, 'command' => 'sintetico'],
                'tenant_id' => (int) $tenantId,
            ], JSON_THROW_ON_ERROR),
            'exception' => "RuntimeException: Fallo sintético de E2E in /dev/null:1\nStack trace:\n#0 {main}",
            'failed_at' => now(),
        ]);

        return $uuid;
    }

    /** El rol de plataforma no puede insertar ni borrar el catálogo (`datos.md §9.6`): lo hace el propietario. */
    private static function resetFeatureFlags(): void
    {
        self::removeFeatureFlags();

        foreach (self::FEATURE_FLAGS as $key) {
            DB::connection('pgsql_owner')->table('feature_flags')->insert([
                'public_id' => (string) Str::ulid(),
                'key' => $key,
                'module_code' => null,
                'name_key' => "flags.{$key}.name",
                'description_key' => "flags.{$key}.description",
                'rollout_unit' => 'tenant',
            ]);
        }

        app(FeatureFlagCatalogInvalidator::class)->forget();
    }

    /** Las reglas caen en cascada con el *flag*. */
    private static function removeFeatureFlags(): void
    {
        DB::connection('pgsql_owner')->table('feature_flags')->whereIn('key', self::FEATURE_FLAGS)->delete();
        app(FeatureFlagCatalogInvalidator::class)->forget();
    }

    /**
     * Borrado lógico de las cuentas (`admin_action_logs` las referencia y es de solo anexar) y retirada de la lista blanca propia.
     */
    public static function teardown(): void
    {
        self::guard();
        self::removeFeatureFlags();

        DB::connection('pgsql_platform')->transaction(function (): void {
            // Las de la semilla y las que dan de alta los E2E (`e2e-bo-alta-…`), que ellos mismos dan de baja si llegan al final.
            $ids = PlatformAdmin::query()->whereIn('email', array_column(self::ACCOUNTS, 0))
                ->orWhere('email', 'like', 'e2e-bo-alta-%@example.com')->pluck('id');

            PlatformAdminInvitation::query()->whereIn('platform_admin_id', $ids)->whereNull('accepted_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            PlatformAdmin::query()->whereIn('id', $ids)->delete();
            // Centros que dan de alta los E2E (slug `e2e-bo-…`): borrado lógico, sus filas son sintéticas.
            DB::connection('pgsql_platform')->table('tenants')->where('slug', 'like', 'e2e-bo-%')->whereNull('deleted_at')
                ->update(['deleted_at' => now()]);
            // Incluye las entradas que añaden los E2E, cuya descripción empieza igual.
            PlatformIpAllowlistEntry::query()->where('description', 'like', self::ALLOWLIST_DESCRIPTION.'%')->delete();

            foreach (['jobs', 'failed_jobs'] as $table) {
                DB::connection('pgsql_platform')->table($table)->where('queue', self::FAILED_JOB_QUEUE)->delete();
            }
        });
    }
}
