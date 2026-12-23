<?php

namespace App\Modules\Core\Infrastructure\Console;

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use App\Modules\Core\Application\ProvisionTenantDefaults;
use App\Support\Audit\AuditActor;
use App\Support\Tenancy\RunsPerTenant;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;

/**
 * REQ-CALIF/permisos.md §4 (1.16-a, `CA-CALIF-025`): siembra de los permisos de `calif` en los centros que ya existían
 * (misma forma que `calif:grant-permissions`). Concede exactamente las concesiones `ProvisionTenantDefaults::CALIF_*`
 * a los roles predefinidos que no tengan **esa concesión** (una previa con otro ámbito no se toca) y **no toca roles
 * personalizados**. Idempotente; escritura por el modelo (auditada). Si falta o está retirado algún permiso no concede
 * nada (issue #387). Solo centros `Activo`. Se vuelve a ejecutar tras cada entrega que declare permisos nuevos.
 *
 * Vive en `Core` porque la escritura en `roles`/`permission_role` es de `Core` (`INV-007`, `AR-08`).
 */
class GrantCalifPermissionsCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'calif:grant-permissions';

    protected $description = 'Concede los permisos de calificaciones a los roles predefinidos de cada tenant existente (REQ-CALIF/permisos.md §4)';

    public function handle(): int
    {
        $required = collect([...ProvisionTenantDefaults::CALIF_PERMISSION_GRANTS, ...ProvisionTenantDefaults::CALIF_PERMISSION_GRUPO_GRANTS, ...ProvisionTenantDefaults::CALIF_PERMISSION_CLASE_GRANTS, ...ProvisionTenantDefaults::CALIF_PERMISSION_UNIDAD_FAMILIAR_GRANTS])->flatten()->unique()->values()->all();
        $retired = $this->retiredPermissionCodes($required);
        $missing = array_values(array_diff($required, $this->registeredPermissionCodes($required), $retired));

        if ($retired !== []) {
            $this->error('Hay permisos retirados en el registro (retired_at informado): '.implode(', ', $retired).'. '
                .'No se concede nada. Revisa el catálogo declarado y vuelve a ejecutar `php artisan platform:sync-registry` (REQ-CALIF/permisos.md §4).');

            return self::FAILURE;
        }

        if ($missing !== []) {
            $this->error('El registro de permisos no está sincronizado: faltan '.implode(', ', $missing).'. '
                .'Ejecuta primero `php artisan platform:sync-registry` y vuelve a lanzar este comando (REQ-CALIF/permisos.md §4).');

            return self::FAILURE;
        }

        $this->eachTenant(function (Tenant $tenant): void {
            AuditActor::actingAs('console', function () use ($tenant): void {
                foreach (['todos' => ProvisionTenantDefaults::CALIF_PERMISSION_GRANTS, 'grupo' => ProvisionTenantDefaults::CALIF_PERMISSION_GRUPO_GRANTS, 'clase' => ProvisionTenantDefaults::CALIF_PERMISSION_CLASE_GRANTS, 'unidad_familiar' => ProvisionTenantDefaults::CALIF_PERMISSION_UNIDAD_FAMILIAR_GRANTS] as $scope => $grants) {
                    foreach ($grants as $roleCode => $permissionCodes) {
                        $role = Role::query()->where('code', $roleCode)->first();

                        if ($role === null) {
                            continue;
                        }

                        foreach ($permissionCodes as $permissionCode) {
                            $exists = PermissionRole::query()
                                // Issue #980: una concesión revocada por el centro (borrado lógico) no se repone.
                                ->withTrashed()
                                ->where('role_id', $role->id)
                                ->where('permission_code', $permissionCode)
                                ->exists();

                            if (! $exists) {
                                PermissionRole::create([
                                    'role_id' => $role->id,
                                    'permission_code' => $permissionCode,
                                    'effect' => 'allow',
                                    'scope' => $scope,
                                ]);

                                $this->line("  {$tenant->slug}: {$roleCode} ← {$permissionCode} ({$scope})");
                            }
                        }
                    }
                }
            });
        });

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string> los de `$codes` que figuran en `permissions` y no están retirados
     */
    protected function registeredPermissionCodes(array $codes): array
    {
        return Permission::query()->whereIn('code', $codes)->whereNull('retired_at')->pluck('code')->all();
    }

    /**
     * @param  list<string>  $codes
     * @return list<string> los de `$codes` que figuran en `permissions` con `retired_at` informado
     */
    protected function retiredPermissionCodes(array $codes): array
    {
        return Permission::query()->whereIn('code', $codes)->whereNotNull('retired_at')->pluck('code')->all();
    }
}
