<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\Models\GroupChangeRequest;
use App\Modules\Alum\Domain\Models\Student;
use App\Modules\Alum\Domain\Models\StudentPhoto;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Alum\Domain\StudentEnrollmentDirectory;
use App\Modules\Alum\Infrastructure\Console\PurgeOrphanStudentPhotosCommand;
use App\Modules\FamUnit\Domain\StudentStageReader;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por
 * ModuleServiceProviderDiscovery, sin registro a mano. Declara el descriptor
 * (no esencial; depende de `curso`, `acad` y `fam_unit`, OPEN-ALUM-28 = A) y el catálogo de permisos de
 * REQ-ALUM/permisos.md §2 (`AR-03`, `ADR-034 §5`). 1.15-a: solo `alumno`.
 */
class AlumServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // Memoiza por petición `groupIdsOf()` (RN-ALUM-63: nunca entre peticiones; el contenedor olvida lo `scoped()`).
        $this->app->scoped(EnrollmentService::class);

        // §7.2 (1.14c): contratos para otros módulos, sin memoización entre llamadas.
        $this->app->bind(StudentDirectory::class, EloquentStudentDirectory::class);
        $this->app->bind(StudentEnrollmentDirectory::class, EloquentStudentEnrollmentDirectory::class);
        // 1.13-a1 (`REQ-ACAD-003`, asistencia.md §8.2.1): lista del grupo y registro único de vetos de matrícula.
        $this->app->bind(EnrollmentRoster::class, EloquentEnrollmentRoster::class);
        // REQ-ACAD/asistencia.md §8.2.1 (1.13-b): «matrículas por persona».
        $this->app->bind(PersonEnrollmentDirectory::class, EloquentPersonEnrollmentDirectory::class);
        $this->app->singleton(EnrollmentVetoRegistry::class, InMemoryEnrollmentVetoRegistry::class);
        // 1.18-a2 (`REQ-INF`, funcional.md §13.2.2 punto 1): contribuciones posteriores a guardar la matrícula.
        $this->app->singleton(EnrollmentPlacementContributionRegistry::class, InMemoryEnrollmentPlacementContributionRegistry::class);
        // `OPEN-ALUM-21` A: `alum` implementa el puerto de etapa que declara `fam_unit`.
        $this->app->bind(StudentStageReader::class, EnrollmentStudentStageReader::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Alum/Database/migrations'));

        if ($this->app->runningInConsole()) {
            $this->commands([PurgeOrphanStudentPhotosCommand::class]);
        }

        // ADR-034 §3: `audit_logs` guarda el alias, nunca el FQCN.
        $morphMap = [
            'alum_student' => Student::class,
            'alum_enrollment' => Enrollment::class,
            'alum_group_change_request' => GroupChangeRequest::class,
            'alum_student_photo' => StudentPhoto::class,
        ];
        Relation::enforceMorphMap($morphMap);
        $this->app->make(AuditTypeRegistry::class)->register('alum', array_keys($morphMap));

        // permisos.md §3.1 (`ADR-044 §3.4`): cuatro resolutores; los de `matricula` cubren también `GroupChangeRequest` (1.15-c, `RN-ALUM-46`).
        $resolvers = $this->app->make(ScopeResolverRegistry::class);
        $resolvers->register(new AlumnoUnidadFamiliarScopeResolver);
        $resolvers->register(new AlumnoGrupoScopeResolver);
        $resolvers->register(new MatriculaGrupoScopeResolver);
        $resolvers->register(new MatriculaUnidadFamiliarScopeResolver);

        // RN-ALUM-26, RN-ACAD-21 (CA-ALUM-027): dos vetos independientes. El de curso de etapa cuenta también las
        // matrículas sin grupo.
        $vetoes = $this->app->make(StructureDeletionVetoRegistry::class);
        $vetoes->register(new EnrollmentStructureDeletionVeto(StructureEntity::Group));
        $vetoes->register(new EnrollmentStructureDeletionVeto(StructureEntity::Course));
        // RN-ALUM-47 (1.15-c, decisión del usuario 2026-11-11 = B): un grupo con solicitudes de cambio `pendiente` (de origen o
        // destino) tampoco se borra. Tercer veto de `alum`, independiente de los de matrícula.
        $vetoes->register(new GroupChangeRequestStructureDeletionVeto);
    }

    public function moduleDescriptor(): array
    {
        return [
            'code' => 'alum',
            'name_key' => 'modules.alum',
            'phase' => '1',
            'depends_on' => ['curso', 'acad', 'fam_unit'],
            'essential' => false,
        ];
    }

    public function declaredPermissions(): array
    {
        // permisos.md §2 (1.15-b): diez códigos. `leer` de `alumno` y de `matricula` admite `grupo` (resolutor de `alum`
        // sobre `TeachingMembership`, RN-ACAD-98) y `unidad_familiar`; el resto, solo `todos`. Ninguno es de categoría
        // especial. Sin `alumno.exportar` ni `*.importar` (§2.1).
        $permissions = [];

        $catalog = [
            'alumno' => ['leer', 'crear', 'actualizar', 'eliminar'],
            'matricula' => ['leer', 'crear', 'actualizar', 'eliminar', 'aprobar', 'exportar'],
        ];

        foreach ($catalog as $resource => $actions) {
            foreach ($actions as $action) {
                $permissions[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "alum.permissions.resources.{$resource}",
                    'applicable_scopes' => $action === 'leer' ? ['todos', 'grupo', 'unidad_familiar'] : ['todos'],
                ];
            }
        }

        return $permissions;
    }
}
