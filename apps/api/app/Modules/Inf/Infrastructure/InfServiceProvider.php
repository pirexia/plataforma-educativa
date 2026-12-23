<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Inf\Domain\Models\InfantCycleAuthorization;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use App\Modules\Inf\Http\InfantRatioExceptionIdempotencyReplayer;
use App\Modules\Inf\Infrastructure\Console\RecordDailyRatiosCommand;
use App\Support\Audit\AuditTypeRegistry;
use App\Support\Modules\DeclaresModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * ADR-056 §3.5 (generado por `php artisan make:module`): descubierto por ModuleServiceProviderDiscovery, sin registro a
 * mano. REQ-INF/funcional.md §8 (`OPEN-INF-02`): no esencial; depende de `curso`, `acad`, `alum` y `fam_unit`. Permisos de
 * `permisos.md §2`, entregas `1.18-a1` y `-a2` (`ciclo_infantil.aprobar`).
 */
class InfServiceProvider extends ServiceProvider implements DeclaresModuleRegistry
{
    public function register(): void
    {
        // La justificación es texto libre que puede citar a un menor: la idempotencia guarda solo una referencia.
        $this->app->bind('idempotency.replayer.inf.ratio-exceptions.store', InfantRatioExceptionIdempotencyReplayer::class);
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
        ];
        Relation::enforceMorphMap($morphMap);
        // #490: alias de auditoría que declara el módulo.
        $this->app->make(AuditTypeRegistry::class)->register('inf', array_keys($morphMap));

        // `RN-ACAD-21`, `CA-INF-015`: vetos sobre la estructura de `acad`.
        $structureVetoes = $this->app->make(StructureDeletionVetoRegistry::class);
        $structureVetoes->register(new InfantCycleLevelStructureDeletionVeto);
        $structureVetoes->register(new InfantGroupStructureDeletionVeto);

        // `RN-INF-06`: veto de ratio sobre el alta, la asignación y el cambio de grupo de `alum` (`OPEN-INF-06`).
        $enrollmentVetoes = $this->app->make(EnrollmentVetoRegistry::class);
        $enrollmentVetoes->register(new InfantRatioEnrollmentVeto(EnrollmentVetoCase::Creation));
        $enrollmentVetoes->register(new InfantRatioEnrollmentVeto(EnrollmentVetoCase::GroupChange));
        // `CA-INF-101` (1.18-a2): una matrícula que consumió una excepción no se anula.
        $enrollmentVetoes->register(new InfantRatioExceptionEnrollmentVeto);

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
        return array_map(static fn (string $action): array => [
            'code' => "ciclo_infantil.{$action}",
            'resource' => 'ciclo_infantil',
            'action' => $action,
            'is_special_category' => false,
            'resource_label_key' => 'inf.permissions.resources.ciclo_infantil',
            'applicable_scopes' => ['todos'],
        ], ['leer', 'actualizar', 'aprobar']);
    }
}
