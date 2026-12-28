<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Inf\Application\AdaptationScopeService;
use App\Modules\Inf\Application\DailyLogScopeService;
use App\Modules\Inf\Application\DevelopmentReportScopeService;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\AdaptationPlanDay;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Modules\Inf\Domain\Models\DevelopmentReportAreaNote;
use App\Modules\Inf\Domain\Models\DevelopmentReportRating;
use App\Modules\Inf\Domain\Models\InfantCycleAuthorization;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use App\Modules\Inf\Http\DailyLogBulkIdempotencyReplayer;
use App\Modules\Inf\Http\InfantRatioExceptionIdempotencyReplayer;
use App\Modules\Inf\Infrastructure\Console\RecordDailyRatiosCommand;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por ModuleServiceProviderDiscovery, sin registro a
 * mano. REQ-INF/funcional.md §8 (`OPEN-INF-02`): no esencial; depende de `curso`, `acad`, `alum` y `fam_unit`. Permisos de
 * `permisos.md §2`, entregas `1.18-a1`, `-a2` (`ciclo_infantil.aprobar`), `-b` (`agenda_infantil.*`), `-c`
 * (`informe_desarrollo.*`) y `-d` (`adaptacion_infantil.*`).
 */
class InfServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // La justificación es texto libre que puede citar a un menor: la idempotencia guarda solo una referencia.
        $this->app->bind('idempotency.replayer.inf.ratio-exceptions.store', InfantRatioExceptionIdempotencyReplayer::class);
        // Del masivo del parte solo se guardan recuentos y `public_id` (§13.3.2 punto 9).
        $this->app->bind('idempotency.replayer.inf.daily-logs.bulk', DailyLogBulkIdempotencyReplayer::class);
        // Memoiza por petición (`ADR-044 §4.7`: nunca entre peticiones).
        $this->app->scoped(DailyLogScopeService::class);
        $this->app->scoped(AdaptationScopeService::class);
        $this->app->scoped(DevelopmentReportScopeService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Modules/Inf/Database/migrations'));

        if ($this->app->runningInConsole()) {
            $this->commands([RecordDailyRatiosCommand::class]);
        }

        // ADR-034 §3: `audit_logs` guarda el alias, nunca el FQCN (datos.md §5).
        $morphMap = [
            'infant_cycle_level' => InfantCycleLevel::class,
            'infant_group' => InfantGroup::class,
            'infant_ratio_rule' => InfantRatioRule::class,
            'infant_ratio_exception' => InfantRatioException::class,
            'infant_ratio_record' => InfantRatioRecord::class,
            'infant_cycle_authorization' => InfantCycleAuthorization::class,
            // Sin prefijo `inf.`, como los anteriores (§13.3.2 punto 12).
            'infant_daily_log' => DailyLog::class,
            'infant_daily_log_entry' => DailyLogEntry::class,
            'infant_adaptation_plan' => AdaptationPlan::class,
            'infant_adaptation_plan_day' => AdaptationPlanDay::class,
            'infant_development_indicator' => DevelopmentIndicator::class,
            'infant_development_report' => DevelopmentReport::class,
            'infant_development_report_rating' => DevelopmentReportRating::class,
            'infant_development_report_area_note' => DevelopmentReportAreaNote::class,
        ];
        Relation::enforceMorphMap($morphMap);
        // #490: alias de auditoría que declara el módulo.
        $this->app->make(AuditTypeRegistry::class)->register('inf', array_keys($morphMap));

        // `RN-ACAD-21`, `CA-INF-015`: vetos sobre la estructura de `acad`.
        $structureVetoes = $this->app->make(StructureDeletionVetoRegistry::class);
        $structureVetoes->register(new InfantCycleLevelStructureDeletionVeto);
        $structureVetoes->register(new InfantGroupStructureDeletionVeto);
        $structureVetoes->register(new InfantDailyLogStructureDeletionVeto);
        $structureVetoes->register(new InfantAdaptationStructureDeletionVeto);
        $structureVetoes->register(new InfantReportStructureDeletionVeto);

        // `CA-INF-054`, §13.4.2 punto 10 (1.18-c): período y escala con informes.
        $this->app->make(AcademicPeriodVetoRegistry::class)->register(new InfantReportAcademicPeriodVeto);
        $this->app->make(GradingScaleVetoRegistry::class)->register(new InfantReportGradingScaleVeto);
        $this->app->make(GradingScaleVetoRegistry::class)->register(new InfantCycleGradingScaleVeto);

        // `RN-INF-06`: veto de ratio sobre el alta, la asignación y el cambio de grupo de `alum` (`OPEN-INF-06`).
        $enrollmentVetoes = $this->app->make(EnrollmentVetoRegistry::class);
        $enrollmentVetoes->register(new InfantRatioEnrollmentVeto(EnrollmentVetoCase::Creation));
        $enrollmentVetoes->register(new InfantRatioEnrollmentVeto(EnrollmentVetoCase::GroupChange));
        // `CA-INF-101` (1.18-a2): una matrícula que consumió una excepción no se anula.
        $enrollmentVetoes->register(new InfantRatioExceptionEnrollmentVeto);
        // `CA-INF-032` (1.18-b): una matrícula con partes no se anula.
        $enrollmentVetoes->register(new InfantDailyLogEnrollmentVeto);
        // `CA-INF-134` (1.18-d): una matrícula con plan de adaptación no se anula.
        $enrollmentVetoes->register(new InfantAdaptationEnrollmentVeto);
        // 1.18-c: una matrícula con informes no se anula.
        $enrollmentVetoes->register(new InfantReportEnrollmentVeto);

        $resolvers = $this->app->make(ScopeResolverRegistry::class);
        $resolvers->register(new InfantDailyLogGroupScopeResolver);
        $resolvers->register(new InfantDailyLogFamilyScopeResolver);
        $resolvers->register(new InfantAdaptationGroupScopeResolver);
        $resolvers->register(new InfantAdaptationFamilyScopeResolver);
        $resolvers->register(new InfantReportGroupScopeResolver);
        $resolvers->register(new InfantReportFamilyScopeResolver);

        // §13.2.2 punto 2: consumo de la excepción tras guardar la matrícula.
        $this->app->make(EnrollmentPlacementContributionRegistry::class)->register(new InfantRatioPlacementContribution);
    }

    public function moduleDescriptor(): array
    {
        return [
            'code' => 'inf',
            'name_key' => 'modules.inf',
            'phase' => '1',
            'depends_on' => ['curso', 'acad', 'alum', 'fam_unit'],
            'essential' => false,
        ];
    }

    public function declaredPermissions(): array
    {
        $permissions = [
            'ciclo_infantil' => ['leer' => ['todos'], 'actualizar' => ['todos'], 'aprobar' => ['todos']],
            'agenda_infantil' => [
                'leer' => ['todos', 'grupo', 'unidad_familiar'],
                'crear' => ['todos', 'grupo'],
                'actualizar' => ['todos', 'grupo'],
                'eliminar' => ['todos'],
                'publicar' => ['todos', 'grupo'],
            ],
            'adaptacion_infantil' => [
                'leer' => ['todos', 'grupo', 'unidad_familiar'],
                'crear' => ['todos', 'grupo'],
                'actualizar' => ['todos', 'grupo'],
                'eliminar' => ['todos'],
                'publicar' => ['todos', 'grupo'],
            ],
            'informe_desarrollo' => [
                'leer' => ['todos', 'grupo', 'unidad_familiar'],
                'crear' => ['todos', 'grupo'],
                'actualizar' => ['todos', 'grupo'],
                'eliminar' => ['todos'],
                'aprobar' => ['todos'],
                'publicar' => ['todos'],
            ],
        ];
        $declared = [];

        foreach ($permissions as $resource => $actions) {
            foreach ($actions as $action => $scopes) {
                $declared[] = [
                    'code' => "{$resource}.{$action}",
                    'resource' => $resource,
                    'action' => $action,
                    'is_special_category' => false,
                    'resource_label_key' => "inf.permissions.resources.{$resource}",
                    'applicable_scopes' => $scopes,
                ];
            }
        }

        return $declared;
    }
}
