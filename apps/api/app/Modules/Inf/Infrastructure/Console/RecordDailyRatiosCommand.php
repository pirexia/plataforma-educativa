<?php

namespace App\Modules\Inf\Infrastructure\Console;

use App\Modules\Inf\Application\InfantRatioCapacity;
use App\Modules\Inf\Infrastructure\Jobs\RecordDailyRatios;
use App\Support\Modules\ModuleAvailability;
use App\Support\Tenancy\RunsPerTenant;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * REQ-INF/operacion.md §4, funcional.md §13.2.2 punto 7 (1.18-a2, `REQ-INF-001`, `RN-INF-09`): encola un trabajo por centro
 * activo **con `inf` contratado**, con la fecha de hoy en su zona. Solo hoy: un día perdido no se recupera (`OPEN-INF-33`).
 * El fallo de un centro se anota y no impide los demás.
 */
class RecordDailyRatiosCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'inf:record-daily-ratios';

    protected $description = 'Anota la ratio de hoy de cada grupo del primer ciclo de Infantil (RN-INF-09)';

    public function handle(ModuleAvailability $modules, InfantRatioCapacity $capacity): int
    {
        $result = self::SUCCESS;

        $this->eachTenant(function (Tenant $tenant) use ($modules, $capacity, &$result): void {
            try {
                if (! $modules->isEnabled('inf')) {
                    return;
                }

                // Sentencia suelta: ver el aviso de `TenantContext::runFor()`.
                RecordDailyRatios::dispatch($tenant->id, $capacity->today()->toDateString());
            } catch (Throwable $e) {
                report($e);
                $this->error("inf:record-daily-ratios: fallo en el centro {$tenant->id}");
                $result = self::FAILURE;
            }
        });

        return $result;
    }
}
