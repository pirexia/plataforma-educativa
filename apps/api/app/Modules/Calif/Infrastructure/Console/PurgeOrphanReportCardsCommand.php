<?php

namespace App\Modules\Calif\Infrastructure\Console;

use App\Modules\Calif\Infrastructure\Jobs\PurgeOrphanReportCards;
use App\Support\Tenancy\RunsPerTenant;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;

/** REQ-CALIF 1.17-a: un trabajo por centro, programado desde `routes/console.php` (planificador pendiente, issue #453). */
class PurgeOrphanReportCardsCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'calif:purge-orphan-report-cards';

    protected $description = 'Despacha el barrido de PDF de boletines huérfanos (REQ-CALIF P4) para cada centro activo';

    public function handle(): int
    {
        $this->eachTenant(function (Tenant $tenant): void {
            PurgeOrphanReportCards::dispatch($tenant->id);
        });

        return self::SUCCESS;
    }
}
