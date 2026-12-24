<?php

namespace App\Modules\Calif\Infrastructure\Jobs;

use App\Modules\Calif\Application\ReportCardRunService;
use App\Support\Audit\AuditActor;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use LogicException;

/** REQ-CALIF/operacion.md §4, P7 (1.17-a): anula las emisiones huérfanas de un centro (cola `default`). */
class CancelStaleReportCardRuns implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
    ) {
        $this->onQueue('default');
    }

    public function handle(ReportCardRunService $runs, TenantContext $tenant): void
    {
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro que debía revisar.');
        }

        $minutes = max(1, (int) config('calif.report_cards.stale_run_minutes', 120));

        AuditActor::actingAs('system', fn () => $runs->cancelStale(CarbonImmutable::now()->subMinutes($minutes)));
    }
}
