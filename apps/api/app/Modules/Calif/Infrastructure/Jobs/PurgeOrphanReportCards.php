<?php

namespace App\Modules\Calif\Infrastructure\Jobs;

use App\Modules\Calif\Application\ReportCardService;
use App\Support\Files\ObjectDeletionFailedException;
use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use LogicException;
use RuntimeException;

/**
 * REQ-CALIF P4 (1.17-a): borra del almacén los PDF del área `calif-report-cards` de un centro que ninguna fila cita y
 * tienen más de `calif.report_cards.orphan_grace_hours` (24). Nunca borra un objeto con fila, tampoco `sustituido`.
 * Patrón de `PurgeOrphanPickupPhotos`.
 */
class PurgeOrphanReportCards implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public readonly int $tenantId,
    ) {
        $this->onQueue('default');
    }

    public function handle(ReportCardService $cards, PrivateObjectStore $objects, TenantContext $tenant): void
    {
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro que debía barrer.');
        }

        $referenced = array_flip($cards->referencedObjectKeys());
        $cutoff = now()->subHours(max(1, (int) config('calif.report_cards.orphan_grace_hours', 24)))->getTimestamp();

        $failed = 0;

        foreach ($objects->keysIn(ReportCardService::AREA) as $key) {
            if (! isset($referenced[$key]) && $objects->lastModified($key) < $cutoff) {
                try {
                    $objects->delete($key);
                } catch (ObjectDeletionFailedException) {
                    $failed++;
                }
            }
        }

        if ($failed > 0) {
            throw new RuntimeException("Barrido de boletines: {$failed} objeto(s) sin borrar.");
        }
    }
}
