<?php

namespace App\Modules\Calif\Infrastructure\Console;

use App\Modules\Calif\Infrastructure\Jobs\CancelStaleReportCardRuns;
use App\Support\Tenancy\RunsPerTenant;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;

/** REQ-CALIF 1.17-a: un trabajo por centro, programado desde `routes/console.php` (planificador pendiente, issue #453). */
class CancelStaleReportCardRunsCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'calif:cancel-stale-report-card-runs';

    protected $description = 'Despacha la anulación de emisiones de boletines sin progreso (REQ-CALIF/operacion.md §4) para cada centro activo';

    public function handle(): int
    {
        $this->eachTenant(function (Tenant $tenant): void {
            CancelStaleReportCardRuns::dispatch($tenant->id);
        });

        return self::SUCCESS;
    }
}
