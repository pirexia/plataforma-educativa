<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Application\StaffDirectory;
use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;
use App\Modules\Acad\Domain\CourseDirectory;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupTutorDirectory;
use App\Modules\Acad\Domain\Models\AcademicPeriod;
use App\Modules\Acad\Domain\Models\Course;
use App\Modules\Acad\Domain\Models\EducationLevel;
use App\Modules\Acad\Domain\Models\Facility;
use App\Modules\Acad\Domain\Models\FacilityBooking;
use App\Modules\Acad\Domain\Models\GradingScale;
use App\Modules\Acad\Domain\Models\GradingScaleValue;
use App\Modules\Acad\Domain\Models\Group;
use App\Modules\Acad\Domain\Models\GroupSubject;
use App\Modules\Acad\Domain\Models\GroupTutor;
use App\Modules\Acad\Domain\Models\Subgroup;
use App\Modules\Acad\Domain\Models\Subject;
use App\Modules\Acad\Domain\Models\TeachingAssignment;
use App\Modules\Acad\Domain\Models\TimeSlot;
use App\Modules\Acad\Domain\Models\Timetable;
use App\Modules\Acad\Domain\Models\TimetableFrame;
use App\Modules\Acad\Domain\Models\TimetableSession;
use App\Modules\Acad\Domain\ReservasPropiosScopeResolver;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Modules\Curso\Domain\AcademicYearDateChangeRegistry;
use App\Modules\Curso\Domain\AcademicYearRolloverRegistry;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-034 §2, §5, §7 y REQ-ACAD/funcional.md §8 (pasos 1.11-b, 1.11d-a, 1.11d-b,
 * 1.12-a y 1.12-b):
 * descubierto por ModuleServiceProviderDiscovery, sin registro a mano. Declara
 * el descriptor (no esencial, depende de `curso`: OPEN-ACAD-10), el catálogo de
 * permisos de `permisos.md §2`, `§2.2` y `§10` —la fuente de verdad, INV-007— y el
 * *morph map* de sus modelos auditables (`AR-06`, `datos.md §4`, `§9.6`); carga
 * las migraciones del módulo (`AR-03`) y registra en `curso` la validación del
 * cambio de fechas del curso (`RN-ACAD-62`, `OPEN-ACAD-24` = B).
 *
 * Único resolutor de ámbito de `acad` (`1.12-b`, `OPEN-ACAD-42`): (`propios`,
 * `reservas`) en `ScopeResolverRegistry`. Los recursos de estructura, períodos,
 * escalas, espacios, asignación docente y horarios no registran ninguno
 * (`permisos.md §3.1`, `ADR-063 §5.1`, `CA-ACAD-037`).
 */
class AcadServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // Memoiza por petición los usuarios resueltos (RN-ACAD-92).
        $this->app->scoped(StaffDirectory::class);

        // RN-ACAD-21: registro de vetos de borrado (vacío hasta que un módulo registra el suyo).
        $this->app->singleton(StructureDeletionVetoRegistry::class, InMemoryStructureDeletionVetoRegistry::class);

        // RN-ACAD-63, RN-ACAD-77 (1.16-a): vetos sobre períodos lectivos y escalas referenciados.
        $this->app->singleton(AcademicPeriodVetoRegistry::class, InMemoryAcademicPeriodVetoRegistry::class);
        $this->app->singleton(GradingScaleVetoRegistry::class, InMemoryGradingScaleVetoRegistry::class);
        // §7.2 (1.16-a, primer consumidor `CALIF`): memoizadas por petición.
        $this->app->scoped(EloquentAcademicPeriodDirectory::class);
        $this->app->bind(AcademicPeriodDirectory::class, static fn ($app): AcademicPeriodDirectory => $app->make(EloquentAcademicPeriodDirectory::class));
        $this->app->scoped(EloquentGradingScaleDirectory::class);
        $this->app->bind(GradingScaleDirectory::class, static fn ($app): GradingScaleDirectory => $app->make(EloquentGradingScaleDirectory::class));

        // §7.2 y §18.7 (1.15-b-t1a): interfaces para `ALUM`, memoizadas por petición.
        $this->app->scoped(EloquentGroupDirectory::class);
        $this->app->bind(GroupDirectory::class, static fn ($app): GroupDirectory => $app->make(EloquentGroupDirectory::class));
        $this->app->scoped(EloquentSubjectDirectory::class);
        $this->app->bind(SubjectDirectory::class, static fn ($app): SubjectDirectory => $app->make(EloquentSubjectDirectory::class));
        $this->app->scoped(EloquentCourseDirectory::class);
        $this->app->bind(CourseDirectory::class, static fn ($app): CourseDirectory => $app->make(EloquentCourseDirectory::class));
        // 1.14c (`OPEN-PRL-09` A): la etapa, para el puerto de etapa que implementa `alum`.
        $this->app->scoped(EloquentEducationLevelDirectory::class);
        $this->app->bind(EducationLevelDirectory::class, static fn ($app): EducationLevelDirectory => $app->make(EloquentEducationLevelDirectory::class));
        $this->app->scoped(EloquentTeachingMembership::class);
        $this->app->bind(GroupTutorDirectory::class, EloquentGroupTutorDirectory::class);
        $this->app->bind(TeachingMembership::class, static fn ($app): TeachingMembership => $app->make(EloquentTeachingMembership::class));
        // 1.13-a1 (`REQ-ACAD-003`, asistencia.md §8.2): lectura del horario para otros módulos.
        $this->app->scoped(EloquentTimetableSessionDirectory::class);
        $this->app->bind(TimetableSessionDirectory::class, static fn ($app): TimetableSessionDirectory => $app->make(EloquentTimetableSessionDirectory::class));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Acad/Database/migrations'));

        // ADR-034 §3: `audit_logs` guarda el alias, nunca el FQCN.
        $morphMap = [
            'education_level' => EducationLevel::class,
            'course' => Course::class,
            'group' => Group::class,
            'subgroup' => Subgroup::class,
            'subject' => Subject::class,
            'group_subject' => GroupSubject::class,
            'academic_period' => AcademicPeriod::class,
            'grading_scale' => GradingScale::class,
            'grading_scale_value' => GradingScaleValue::class,
            // 1.12-a (datos.md §9.6).
            'facility' => Facility::class,
            'timetable' => Timetable::class,
            'teaching_assignment' => TeachingAssignment::class,
            'group_tutor' => GroupTutor::class,
            'timetable_frame' => TimetableFrame::class,
            'time_slot' => TimeSlot::class,
            'timetable_session' => TimetableSession::class,
            // 1.12-b (datos.md §9.6).
            'facility_booking' => FacilityBooking::class,
        ];
        Relation::enforceMorphMap($morphMap);
        $this->app->make(AuditTypeRegistry::class)->register('acad', array_keys($morphMap));

        // permisos.md §10.2 (`OPEN-ACAD-42`): `reservas.eliminar` admite `propios`.
        $this->app->make(ScopeResolverRegistry::class)->register(new ReservasPropiosScopeResolver);

        // RN-ACAD-62: «el cambio de fechas no deja fuera ningún período lectivo
        // vivo». `curso` la ejecuta (con su FOR UPDATE retenido, RN-CURSO-51)
        // solo si `acad` está contratado en el centro (RN-CURSO-52).
        $this->app->make(AcademicYearDateChangeRegistry::class)->register($this->app->make(PeriodsOutsideAcademicYearCheck::class));

        // RN-ACAD-145 (1.12b, `REQ-CURSO-002`): el participante de `acad` en la apertura del curso siguiente. `curso`
        // lo invoca solo si `acad` está contratado en el centro (RN-CURSO-62).
        $this->app->make(AcademicYearRolloverRegistry::class)->register($this->app->make(AcadRolloverParticipant::class));
    }

    public function moduleDescriptor(): array
    {
        return [
            'code' => 'acad',
            'name_key' => 'modules.acad',
            'phase' => '1',
            'depends_on' => ['curso'],
            'essential' => false,
        ];
    }

    public function declaredPermissions(): array
    {
        $permissions = [];

        // permisos.md §2 y §2.2: dos recursos independientes (RN-ACAD-50), cuatro
        // acciones cada uno, todas de ámbito `todos` explícito (ADR-044 §4.1).
        // Ni `exportar` ni `importar` (§2.1): sin endpoint, un permiso invita a
        // concederlo creyendo que hace algo.
        foreach (['estructura_academica', 'configuracion_academica'] as $resource) {
            foreach (['leer', 'crear', 'actualizar', 'eliminar'] as $action) {
                $permissions[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "acad.permissions.resources.{$resource}",
                    'applicable_scopes' => ['todos'],
                ];
            }
        }

        // permisos.md §10.1 (1.12-a, `REQ-ACAD-002`): tres recursos de ámbito `todos`.
        // Ni `exportar` ni `importar` de `horarios` (`OPEN-ACAD-38`, `-39`; sin
        // endpoint, un permiso invita a concederlo creyendo que hace algo).
        foreach (['asignacion_docente', 'espacios', 'horarios'] as $resource) {
            foreach (['leer', 'crear', 'actualizar', 'eliminar'] as $action) {
                $permissions[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "acad.permissions.resources.{$resource}",
                    'applicable_scopes' => ['todos'],
                ];
            }
        }

        // permisos.md §10.1 (1.12-b): `reservas`, sin `actualizar` (las reservas no se editan,
        // `RN-ACAD-142`). `eliminar` admite `todos` y `propios` (`OPEN-ACAD-42`).
        foreach (['leer', 'crear', 'eliminar'] as $action) {
            $permissions[] = [
                'code' => "reservas.{$action}",
                'resource' => 'reservas',
                'action' => $action,
                'is_special_category' => false,
                'resource_label_key' => 'acad.permissions.resources.reservas',
                'applicable_scopes' => $action === 'eliminar' ? ['todos', 'propios'] : ['todos'],
            ];
        }

        return $permissions;
    }
}
