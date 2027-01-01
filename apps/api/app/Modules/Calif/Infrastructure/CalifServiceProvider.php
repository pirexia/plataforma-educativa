<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Modules\Calif\Domain\Models\CompetencyResult;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Calif\Domain\Models\ReportCardSettings;
use App\Modules\Calif\Domain\Models\ReportCardValidation;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplateSource;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\JsonCompetencyTemplateSource;
use App\Modules\Calif\Infrastructure\Console\CancelStaleReportCardRunsCommand;
use App\Modules\Calif\Infrastructure\Console\PurgeOrphanReportCardsCommand;
use App\Modules\Curso\Domain\AcademicYearClosureRegistry;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por ModuleServiceProviderDiscovery, sin registro a
 * mano. Declara el descriptor (no esencial; depende de `curso`, `acad` y `alum`, `OPEN-CALIF-01` = A, funcional.md §8) y
 * los permisos de `permisos.md §2` (`AR-03`, `ADR-034 §5`).
 */
class CalifServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // Memoiza por petición (`ADR-044 §4.7`: nunca entre peticiones; el contenedor olvida lo `scoped()`).
        $this->app->scoped(CalifScopeService::class);
        // competencias-1.16-c.md §4: las plantillas se leen solo por su interfaz; memoizadas por petición.
        $this->app->scoped(CompetencyTemplateSource::class, JsonCompetencyTemplateSource::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Calif/Database/migrations'));

        if ($this->app->runningInConsole()) {
            $this->commands([CancelStaleReportCardRunsCommand::class, PurgeOrphanReportCardsCommand::class]);
        }

        // ADR-034 §3: `audit_logs` guarda el alias, nunca el FQCN (datos.md §4).
        $morphMap = [
            'evaluation_period' => EvaluationPeriod::class,
            'grading_scale_assignment' => GradingScaleAssignment::class,
            'group_evaluation' => GroupEvaluation::class,
            'grade' => Grade::class,
            'grading_component' => GradingComponent::class,
            'component_grade' => ComponentGrade::class,
            'group_evaluation_transition' => GroupEvaluationTransition::class,
            'report_card_settings' => ReportCardSettings::class,
            'report_card_run' => ReportCardRun::class,
            'report_card' => ReportCard::class,
            'report_card_validation' => ReportCardValidation::class,
            'competency_catalog' => CompetencyCatalog::class,
            'competency' => Competency::class,
            'competency_descriptor' => CompetencyDescriptor::class,
            'competency_result' => CompetencyResult::class,
        ];
        Relation::enforceMorphMap($morphMap);
        // #490: alias de auditoría que declara el módulo.
        $this->app->make(AuditTypeRegistry::class)->register('calif', array_keys($morphMap));

        // permisos.md §3.1 (`ADR-063 §5.2`): los resolutores los registra el módulo dueño del recurso.
        $resolvers = $this->app->make(ScopeResolverRegistry::class);
        $resolvers->register(new CalifGrupoScopeResolver('evaluacion'));
        $resolvers->register(new CalifGrupoScopeResolver('calificacion'));
        $resolvers->register(new CalifClaseScopeResolver('evaluacion'));
        $resolvers->register(new CalifClaseScopeResolver('calificacion'));
        $resolvers->register(new CalifUnidadFamiliarScopeResolver);
        // `1.17-a`: `boletin` (emisiones y boletines).
        $resolvers->register(new CalifGrupoScopeResolver('boletin'));
        $resolvers->register(new CalifBoletinUnidadFamiliarScopeResolver);
        // `1.16-c2`: valoraciones por competencia.
        $resolvers->register(new CalifGrupoScopeResolver('evaluacion_competencias'));
        $resolvers->register(new CalifUnidadFamiliarScopeResolver('evaluacion_competencias', CompetencyResult::class));

        // RN-CALIF-14, -17 y -29: vetos sobre la estructura de `acad`.
        $this->app->make(AcademicPeriodVetoRegistry::class)->register(new EvaluationPeriodAcademicPeriodVeto);
        $scaleVetoes = $this->app->make(GradingScaleVetoRegistry::class);
        $scaleVetoes->register(new ScaleAssignmentGradingScaleVeto);
        $scaleVetoes->register(new GradeGradingScaleVeto);
        // RN-CALIF-75 (1.16-c1): el catálogo de competencias referencia la etapa y la escala.
        $scaleVetoes->register(new CompetencyCatalogGradingScaleVeto);
        $structureVetoes = $this->app->make(StructureDeletionVetoRegistry::class);
        $structureVetoes->register(new GroupEvaluationStructureDeletionVeto);
        $structureVetoes->register(new GradeSubjectStructureDeletionVeto);
        // RN-CALIF-38 (issue #897): configuración de la evaluación que referencia etapas y asignaturas.
        $structureVetoes->register(new EvaluationPeriodStructureDeletionVeto);
        $structureVetoes->register(new ScaleAssignmentStructureDeletionVeto(StructureEntity::EducationLevel));
        $structureVetoes->register(new ScaleAssignmentStructureDeletionVeto(StructureEntity::Subject));
        $structureVetoes->register(new CompetencyCatalogStructureDeletionVeto);

        // RN-CALIF-29: veto de anulación de matrícula con calificaciones vivas, en el registro único de `alum`.
        $this->app->make(EnrollmentVetoRegistry::class)->register(new GradeEnrollmentVeto);
        $this->app->make(EnrollmentVetoRegistry::class)->register(new CompetencyResultEnrollmentVeto);

        // RN-CALIF-28: no se cierra un curso académico con evaluaciones de grupo sin publicar.
        $this->app->make(AcademicYearClosureRegistry::class)->register(new UnpublishedEvaluationsClosureCheck);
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
        // permisos.md §2, entregas `1.16-a`, `1.16-b` (`evaluacion.aprobar` y `.publicar`) y `1.17-a` y `1.17-b1` (`boletin`). Ámbitos explícitos
        // (`ADR-044 §4.1`); ninguno es de categoría especial.
        $catalog = [
            'configuracion_evaluacion' => [
                'leer' => ['todos'],
                'crear' => ['todos'],
                'actualizar' => ['todos'],
                'eliminar' => ['todos'],
            ],
            'evaluacion' => [
                'leer' => ['todos', 'grupo', 'clase'],
                'crear' => ['todos'],
                'aprobar' => ['todos', 'grupo'],
                'publicar' => ['todos'],
            ],
            'calificacion' => [
                'leer' => ['todos', 'grupo', 'clase', 'unidad_familiar'],
                'actualizar' => ['todos', 'clase'],
            ],
            'evaluacion_competencias' => [
                'leer' => ['todos', 'grupo', 'unidad_familiar'],
                'actualizar' => ['todos', 'grupo'],
            ],
            'boletin' => [
                'leer' => ['todos', 'grupo', 'unidad_familiar'],
                'crear' => ['todos', 'grupo'],
                'firmar' => ['todos', 'grupo'],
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
                    'resource_label_key' => "calif.permissions.resources.{$resource}",
                    'applicable_scopes' => $scopes,
                ];
            }
        }

        return $permissions;
    }
}
