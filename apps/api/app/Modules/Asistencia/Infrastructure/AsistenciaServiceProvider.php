<?php

namespace App\Modules\Asistencia\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Asistencia\Application\AttendanceScopeService;
use App\Modules\Asistencia\Domain\Events\UnjustifiedAbsenceThresholdReached;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use App\Modules\Asistencia\Http\AttendanceJustificationIdempotencyReplayer;
use App\Modules\Asistencia\Http\AttendanceRollIdempotencyReplayer;
use App\Modules\Asistencia\Infrastructure\Listeners\NotifyGuardiansOfUnjustifiedAbsences;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por ModuleServiceProviderDiscovery, sin registro a
 * mano. Declara el descriptor (no esencial; depende de `curso`, `acad` y `alum`, `OPEN-ACAD-45` = A, asistencia.md §8.1;
 * `fam_unit` desde `1.13-b`) y el catálogo de permisos de `asistencia.md §7.1` (`AR-03`, `ADR-034 §5`): entrega `a`
 * (`asistencia.leer`, `.crear`, `.actualizar`, `.eliminar`) y entrega `b` (`asistencia.aprobar`,
 * `configuracion_asistencia.leer` y `.actualizar`; `asistencia.leer` admite además `unidad_familiar`).
 */
class AsistenciaServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // Memoiza por petición (`RN-ACAD-183`, `ADR-044 §4.7`: nunca entre peticiones; el contenedor olvida lo `scoped()`).
        $this->app->scoped(AttendanceScopeService::class);

        // La respuesta del alta lleva nombres de menores: la idempotencia guarda solo una referencia (`IdempotencyReplayer`).
        $this->app->bind('idempotency.replayer.asistencia.rolls.store', AttendanceRollIdempotencyReplayer::class);
        $this->app->bind('idempotency.replayer.asistencia.justifications.store', AttendanceJustificationIdempotencyReplayer::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Asistencia/Database/migrations'));

        // ADR-034 §3: `audit_logs` guarda el alias, nunca el FQCN (asistencia.md §5.6).
        $morphMap = [
            'attendance_roll' => AttendanceRoll::class,
            'attendance_mark' => AttendanceMark::class,
            'attendance_setting' => AttendanceSetting::class,
            'attendance_alert' => AttendanceAlert::class,
        ];
        Relation::enforceMorphMap($morphMap);
        $this->app->make(AuditTypeRegistry::class)->register('asistencia', array_keys($morphMap));

        // asistencia.md §7.2 (`ADR-063 §5.2`): los resolutores los registra el módulo dueño del recurso.
        $resolvers = $this->app->make(ScopeResolverRegistry::class);
        $resolvers->register(new AsistenciaGrupoScopeResolver);
        $resolvers->register(new AsistenciaClaseScopeResolver);
        // RN-ACAD-182 (1.13-b): `unidad_familiar`, solo `asistencia.leer`, solo marcas.
        $resolvers->register(new AsistenciaUnidadFamiliarScopeResolver);

        Event::listen(UnjustifiedAbsenceThresholdReached::class, NotifyGuardiansOfUnjustifiedAbsences::class);

        // RN-ACAD-175: veto de anulación de matrícula con marcas vivas, en el registro único de `alum` (§8.2.1).
        $this->app->make(EnrollmentVetoRegistry::class)->register(new AttendanceMarkEnrollmentVeto);
        // RN-ACAD-176: un grupo con pases vivos no se borra (`StructureDeletionVetoRegistry` de `acad`).
        $this->app->make(StructureDeletionVetoRegistry::class)->register(new AttendanceRollGroupDeletionVeto);
    }

    public function moduleDescriptor(): array
    {
        return [
            'code' => 'asistencia',
            'name_key' => 'modules.asistencia',
            'phase' => '1',
            'depends_on' => ['curso', 'acad', 'alum', 'fam_unit'],
            'essential' => false,
            // `REQ-ACAD-003` punto 3 (§8.4, `OPEN-COM-34`): desactivable por el usuario y el centro (`RN-COM-06`). Sin enlace:
            // la vista de familia llega con `1.22`. Del menor, solo el nombre de pila y nunca en el asunto (`RN-COM-08`).
            'notification_types' => [[
                'code' => 'asistencia.faltas_sin_justificar',
                'category' => 'servicio_educativo',
                'priority' => 'normal',
                'channels' => ['email'],
                'link' => false,
                'params' => [['name' => 'alumno', 'student' => true], ['name' => 'faltas']],
            ]],
        ];
    }

    public function declaredPermissions(): array
    {
        // asistencia.md §7.1. Entrega `a`: `leer` admite `todos`, `grupo` y `clase`; `crear` y `actualizar`, `todos`, `grupo` y
        // `clase`; `eliminar`, `todos` y `grupo`. Entrega `b`: `leer` admite además `unidad_familiar` (ampliación compatible,
        // precedente `RN-ALUM-61`); `aprobar` (justificar), `todos` y `grupo`; `configuracion_asistencia.leer` y `.actualizar`,
        // solo `todos`. Ninguno es de categoría especial (no hay motivo ni dato de salud, `RN-ACAD-168`, `-184`). Sin
        // `exportar` ni `importar`.
        $catalog = [
            'asistencia' => [
                'leer' => ['todos', 'grupo', 'clase', 'unidad_familiar'],
                'crear' => ['todos', 'grupo', 'clase'],
                'actualizar' => ['todos', 'grupo', 'clase'],
                'eliminar' => ['todos', 'grupo'],
                'aprobar' => ['todos', 'grupo'],
            ],
            'configuracion_asistencia' => [
                'leer' => ['todos'],
                'actualizar' => ['todos'],
            ],
        ];

        $permissions = [];

        foreach ($catalog as $resource => $actions) {
            foreach ($actions as $action => $scopes) {
                $permissions[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "asistencia.permissions.resources.{$resource}",
                    'applicable_scopes' => $scopes,
                ];
            }
        }

        return $permissions;
    }
}
