<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Domain\Models\DataExport;
use App\Support\Files\ForeignObjectKeyException;
use App\Support\Files\PrivateObjectStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * operacion.md §4/datos.md §A.9: el artefacto es regenerable. Se borra el
 * objeto **y** la fila (borrado físico: una exportación vencida no es un
 * registro de negocio que conservar, a diferencia de `user_imports`).
 *
 * `INV-001` (#612): el objeto se borra con `PrivateObjectStore`, que solo
 * admite claves bajo el prefijo del centro en curso. Una clave ajena no se
 * borra, la fila se conserva para investigarla y el resto se sigue purgando.
 */
class PurgeExpiredExports implements ShouldQueue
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

    public function handle(PrivateObjectStore $objects): void
    {
        DataExport::query()
            ->where('expires_at', '<', now())
            ->get()
            ->each(function (DataExport $export) use ($objects): void {
                if ($export->object_key !== null) {
                    try {
                        $objects->delete($export->object_key);
                    } catch (ForeignObjectKeyException) {
                        Log::error('Purga de exportaciones: clave de objeto ajena al centro; no se borra.', [
                            'tenant_id' => $this->tenantId,
                            'data_export' => $export->public_id,
                        ]);

                        return;
                    }
                }

                $export->forceDelete();
            });
    }
}
