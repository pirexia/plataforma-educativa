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
 * REQ-COM/permisos.md §3, operacion.md §3 (1.19a-2): siembra de
 * `ProvisionTenantDefaults::NOTIFICATION_PERMISSION_GRANTS` en los centros que ya
 * existían. Mismo patrón que `GrantNotificationPermissionsCommand`: idempotente, no toca
 * roles personalizados, no repone concesiones revocadas (#980), escritura por el
 * modelo, solo centros `Activo`, y no concede nada si falta o está retirado algún
 * permiso (#387).
 */
class GrantNotificationPermissionsCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'core:grant-notification-permissions';

    protected $description = 'Concede los permisos del motor de avisos a los roles predefinidos de cada tenant existente (REQ-COM/operacion.md §3)';

    public function handle(): int
    {
        $required = collect(ProvisionTenantDefaults::NOTIFICATION_PERMISSION_GRANTS)->flatten()->unique()->values()->all();
        $retired = $this->retiredPermissionCodes($required);
        $missing = array_values(array_diff($required, $this->registeredPermissionCodes($required), $retired));

        // Issue #387 B-5, CA-ACAD-041: un permiso retirado (`retired_at`) sigue
        // en `permissions` pero ya no se declara; concederlo dejaría
        // concesiones a algo que `platform:sync-registry` ha dado de baja.
        if ($retired !== []) {
            $this->error('Hay permisos retirados en el registro (retired_at informado): '.implode(', ', $retired).'. '
                .'No se concede nada. Revisa el catálogo declarado y vuelve a ejecutar `php artisan platform:sync-registry` (REQ-COM/operacion.md §3).');

            return self::FAILURE;
        }

        if ($missing !== []) {
            $this->error('El registro de permisos no está sincronizado: faltan '.implode(', ', $missing).'. '
                .'Ejecuta primero `php artisan platform:sync-registry` y vuelve a lanzar este comando (REQ-COM/operacion.md §3).');

            return self::FAILURE;
        }

        $this->eachTenant(function (Tenant $tenant): void {
            AuditActor::actingAs('console', function () use ($tenant): void {
                foreach (ProvisionTenantDefaults::NOTIFICATION_PERMISSION_GRANTS as $roleCode => $permissionCodes) {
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
                                'scope' => 'todos',
                            ]);

                            $this->line("  {$tenant->slug}: {$roleCode} ← {$permissionCode}");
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
