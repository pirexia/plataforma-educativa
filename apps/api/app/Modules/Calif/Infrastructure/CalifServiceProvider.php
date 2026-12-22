<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por ModuleServiceProviderDiscovery, sin registro a
 * mano. Declara el descriptor (no esencial; depende de `curso`, `acad` y `alum`, `OPEN-CALIF-01` = A, funcional.md §8) y
 * los permisos de `permisos.md §2` (`AR-03`, `ADR-034 §5`).
 *
 * De la entrega `1.16-a` faltan aquí `evaluacion.leer`, `calificacion.leer` y `calificacion.actualizar`: admiten ámbitos
 * restringidos y `AR-10` exige, a la vez, su entrada en el mapa cerrado con los modelos y los ficheros sancionados, que
 * llegan con las migraciones y los servicios (tramos T2 y T3).
 */
class CalifServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Calif/Database/migrations'));

        // RN-CALIF-29: veto de anulación de matrícula con calificaciones vivas, en el registro único de `alum`.
        $this->app->make(EnrollmentVetoRegistry::class)->register(new GradeEnrollmentVeto);
    }

    public function moduleDescriptor(): array
    {
        return [
            'code' => 'calif',
            'name_key' => 'modules.calif',
            'phase' => '1',
            'depends_on' => ['curso', 'acad', 'alum'],
            'essential' => false,
        ];
    }

    public function declaredPermissions(): array
    {
        // permisos.md §2: solo ámbito `todos` explícito (ADR-044 §4.1); ninguno es de categoría especial.
        $catalog = [
            'configuracion_evaluacion' => ['leer', 'crear', 'actualizar', 'eliminar'],
            'evaluacion' => ['crear'],
        ];

        $permissions = [];

        foreach ($catalog as $resource => $actions) {
            foreach ($actions as $action) {
                $permissions[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "calif.permissions.resources.{$resource}",
                    'applicable_scopes' => ['todos'],
                ];
            }
        }

        return $permissions;
    }
}
