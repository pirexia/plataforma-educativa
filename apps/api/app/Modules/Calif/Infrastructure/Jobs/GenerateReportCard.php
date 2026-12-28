<?php

namespace App\Modules\Calif\Infrastructure\Jobs;

use App\Modules\Calif\Application\ReportCardGenerator;
use App\Support\Audit\AuditActor;
use App\Support\Pdf\PdfRendererUnavailable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use LogicException;
use Throwable;

/**
 * REQ-CALIF/operacion.md §4, `RN-CALIF-51`, P2, P9 (1.17-a, `INV-012`): genera un boletín. Cola `calif-pdf`. La carga son
 * **identificadores**: nunca HTML ni datos del alumno. El contexto del centro lo fija `TenancyServiceProvider` desde la
 * carga; `handle()` comprueba que coincide (`INV-001`).
 *
 * P2: intentos y esperas propios, no los del `worker`; solo `PdfRendererUnavailable` y los fallos inesperados reintentan.
 */
class GenerateReportCard implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const QUEUE = 'calif-pdf';

    public int $tries = 5;

    /** #1154: en el último intento caben dos renders; menor que el `retry_after` (180 s) de la conexión. */
    public int $timeout = 170;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $reportCardId,
    ) {
        $this->onQueue(self::QUEUE);
    }

    /** @return list<int> segundos */
    public function backoff(): array
    {
        return [30, 60, 120, 300, 300];
    }

    public function handle(ReportCardGenerator $generator, TenantContext $tenant): void
    {
        $this->assertTenant($tenant);

        AuditActor::actingAs('system', fn () => $generator->generate($this->reportCardId, $this->attempts() >= $this->tries));
    }

    public function failed(Throwable $exception): void
    {
        $this->assertTenant(app(TenantContext::class));

        AuditActor::actingAs('system', fn () => app(ReportCardGenerator::class)->fail(
            $this->reportCardId,
            $exception instanceof PdfRendererUnavailable ? 'renderer_unavailable' : 'unexpected',
        ));
    }

    private function assertTenant(TenantContext $tenant): void
    {
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro del boletín.');
        }
    }
}
