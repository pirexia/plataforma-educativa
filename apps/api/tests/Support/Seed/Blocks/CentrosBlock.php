<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\ModuleSubscription;
use App\Models\User;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\Models\UserInvitation;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Modules\Core\Domain\TenantProvisioner;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantResolutionCache;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\SeedCatalog;
use Tests\Support\Seed\SyntheticAccounts;
use Tests\Support\Seed\SyntheticDocuments;

/**
 * REQ-SEED bloque `centros` (`RN-SEED-27`, `-44`). La fila de `tenants` ya existe (la inserta el generador con
 * `is_synthetic = true` antes del lote): aquí se aprovisiona por la superficie pública de `Core` (`ADR-048`), se fijan
 * el color de marca y los módulos contratados.
 *
 * `RN-SEED-10`: `TenantProvisioner::provision` emite la invitación del administrador. Su correo se descarta (cola
 * `null` mientras dura la llamada) y la invitación, cuyo token nadie tiene, queda revocada. El administrador queda
 * activado con la contraseña de la invocación y con pasaporte ficticio (`OPEN-SEED-03`).
 */
final class CentrosBlock implements SeedBlock
{
    private const REASON = 'REQ-SEED: centro de demostración con datos sintéticos.';

    public function __construct(private readonly TenantProvisioner $provisioner) {}

    public function code(): string
    {
        return 'centros';
    }

    public function moduleCode(): ?string
    {
        return null;
    }

    public function previousBlocks(): array
    {
        return [];
    }

    public function runsInline(): bool
    {
        return true;
    }

    public function prepare(BlockContext $context): void
    {
        foreach ($context->profile()->modules() as $module) {
            if (ModuleSubscription::on('pgsql_platform')->select('id')->where('module_code', $module)->exists()) {
                continue;
            }

            // La suscripción solo se confirma si su auditoría (conexión de tenant) se escribió.
            DB::connection('pgsql_platform')->transaction(fn () => ModuleSubscription::on('pgsql_platform')->create([
                'module_code' => $module, 'enabled' => true, 'enabled_at' => now(), 'reason' => self::REASON,
            ]));
        }
    }

    public function batches(BlockContext $context): int
    {
        return 1;
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $profile = $context->profile();
        [$givenName, $familyName] = SeedCatalog::personName($random);
        $tenant = Tenant::query()->findOrFail($context->tenantId);

        $this->withoutQueuedMail(fn () => $this->provisioner->provision(
            $tenant,
            new TenantInitialSettings('es-ES', ['es-ES', 'en', 'de', 'fr'], 'Europe/Madrid', 'EUR'),
            new TenantAdministrator($profile->adminEmail(), $givenName, $familyName),
        ));

        $admin = User::query()->where('email', $profile->adminEmail())->firstOrFail();
        $admin->person?->forceFill([
            'family_name_2' => SeedCatalog::familyName($random), 'contact_email' => $profile->adminEmail(), 'locale' => 'es-ES',
            'document_type' => 'pasaporte', 'document_number' => SyntheticDocuments::passport('A', 1),
        ])->save();
        SyntheticAccounts::activate($admin, $context->passwordHash, $admin);

        TenantSetting::query()->firstOrFail()->update(['color_primary' => $profile->primaryColor()]);

        foreach (UserInvitation::query()->whereNull('revoked_at')->whereNull('accepted_at')->get() as $invitation) {
            $invitation->forceFill(['revoked_at' => now()])->save();
        }

        return [
            'tenants' => 1,
            'users' => DB::table('users')->where('tenant_id', $context->tenantId)->count(),
            'roles' => DB::table('roles')->where('tenant_id', $context->tenantId)->count(),
            'module_subscriptions' => count($profile->modules()),
        ];
    }

    public function afterBatch(BlockContext $context): void
    {
        TenantResolutionCache::forget($context->profile()->value);
        Cache::forget("tenant:{$context->tenantId}:settings");

        foreach ($context->profile()->modules() as $module) {
            Cache::forget("modules:{$module}:enabled");
        }
    }

    public function export(BlockContext $context): array
    {
        $tenantId = $context->tenantId;
        $platform = DB::connection('pgsql_platform');
        $rows = fn ($query): array => $query->get()->map(fn (object $row): array => (array) $row)->all();

        return [
            'students' => $context->studentCount,
            'tenant' => (array) $platform->table('tenants')->where('id', $tenantId)->first(['slug', 'name', 'status', 'is_synthetic']),
            'modules' => $platform->table('module_subscriptions')->where('tenant_id', $tenantId)->where('enabled', true)
                ->orderBy('module_code')->pluck('module_code')->all(),
            'settings' => $rows(DB::table('tenant_settings')->where('tenant_id', $tenantId)
                ->select(['default_locale', 'active_locales', 'timezone', 'currency', 'color_primary'])),
            'users' => $rows(DB::table('users')->join('people', 'people.id', '=', 'users.person_id')
                ->where('users.tenant_id', $tenantId)->where('users.email', $context->profile()->adminEmail())
                ->select(['users.email', 'users.status', 'people.given_name', 'people.family_name_1', 'people.family_name_2',
                    'people.document_type', 'people.document_number', 'people.locale'])),
            'grants' => $rows(DB::table('roles')->leftJoin('permission_role', 'permission_role.role_id', '=', 'roles.id')
                ->where('roles.tenant_id', $tenantId)
                ->orderBy('roles.code')->orderBy('permission_role.permission_code')->orderBy('permission_role.scope')
                ->select(['roles.code', 'permission_role.permission_code', 'permission_role.effect', 'permission_role.scope'])),
        ];
    }

    public function verify(BlockContext $context): array
    {
        return DB::table('users')->where('tenant_id', $context->tenantId)->where('email', $context->profile()->adminEmail())
            ->where('status', 'activo')->exists() ? [] : ['centros.admin_not_active'];
    }

    /** `RN-SEED-10`, `CA-SEED-014`: lo que se encole en la conexión por defecto durante la llamada se descarta. */
    private function withoutQueuedMail(Closure $callback): void
    {
        $default = config('queue.default');
        config(['queue.connections.seed_discard' => ['driver' => 'null'], 'queue.default' => 'seed_discard']);

        try {
            $callback();
        } finally {
            config(['queue.default' => $default]);
        }
    }
}
