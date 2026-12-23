<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007, `OPEN-079-09`: borrado **físico** por lotes de los avisos
 * creados hace más de `core.notification_retention_months` meses y de sus
 * entregas (primero las entregas, por la clave foránea). No es una entidad
 * crítica (`INV-004`) y no se audita (`ADR-079 §4.1.8`). Idempotente: repetirla
 * no encuentra nada. El centro lo fija el *payload* de la cola
 * (`TenancyServiceProvider`), como en las demás purgas por tenant.
 */
class PurgeExpiredNotifications implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
    ) {
        $this->onQueue('core-maintenance');
    }

    public function handle(): void
    {
        $cutoff = now()->subMonths((int) config('core.notification_retention_months'));
        $batch = (int) config('core.notification_purge_batch_size');

        do {
            $ids = Notification::query()
                ->withTrashed()
                ->where('created_at', '<', $cutoff)
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit($batch)
                ->pluck('id')
                ->all();

            if ($ids !== []) {
                DB::transaction(function () use ($ids): void {
                    NotificationDelivery::query()->withTrashed()->whereIn('notification_id', $ids)->forceDelete();
                    Notification::query()->withTrashed()->whereIn('id', $ids)->forceDelete();
                });
            }
        } while (count($ids) === $batch);
    }
}
