<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Domain\Models\DataExport;
use App\Support\Files\ForeignObjectKeyException;
use App\Support\Files\ObjectDeletionFailedException;
use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use LogicException;
use RuntimeException;

/**
 * operacion.md §4/datos.md §A.9: el artefacto es regenerable. Se borra el
 * objeto **y** la fila (borrado físico: una exportación vencida no es un
 * registro de negocio que conservar, a diferencia de `user_imports`).
 *
 * `INV-001` (#612): el objeto se borra con `PrivateObjectStore`, que solo
 * admite claves bajo el prefijo del centro en curso. Con una clave ajena
 * (`OPEN-CORE-71` = A) no se borra el objeto ni la fila, el resto se sigue
 * purgando y el trabajo termina fallando para que quede en `failed_jobs`.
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

    public function handle(PrivateObjectStore $objects, TenantContext $tenant): void
    {
        // `RN-STO-08`: el contexto lo fija el mecanismo de colas; se comprueba antes de borrar nada (`INV-001`).
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro que debía purgar.');
        }

        $foreign = 0;
        $failed = 0;

        DataExport::query()
            ->where('expires_at', '<', now())
            ->get()
            ->each(function (DataExport $export) use ($objects, &$foreign, &$failed): void {
                if ($export->object_key !== null) {
                    try {
                        $objects->delete($export->object_key);
                    } catch (ForeignObjectKeyException) {
                        Log::error('Purga de exportaciones: clave de objeto ajena al centro; no se borra.', [
                            'tenant_id' => $this->tenantId,
                            'data_export' => $export->public_id,
                        ]);
                        $foreign++;

                        return;
                    } catch (ObjectDeletionFailedException) {
                        // La fila se conserva: la siguiente pasada lo reintenta (issue #912).
                        $failed++;

                        return;
                    }
                }

                $export->forceDelete();
            });

        if ($foreign > 0) {
            throw new RuntimeException("Purga de exportaciones: {$foreign} clave(s) de objeto ajena(s) al centro.");
        }

        if ($failed > 0) {
            throw new RuntimeException("Purga de exportaciones: {$failed} objeto(s) sin borrar en el almacén.");
        }
    }
}
