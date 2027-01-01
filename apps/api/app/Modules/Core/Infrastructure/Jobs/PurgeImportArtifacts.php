<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Domain\Models\UserImport;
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
 * operacion.md §4/§5, `RN-CORE-21`, `CA-CORE-035`: el CSV fuente y el
 * informe de errores contienen datos personales de todo el personal del
 * centro. Se purgan los **objetos**, no la fila: `user_imports` conserva
 * el registro de que hubo una importación (datos.md §A.9).
 *
 * `INV-001` (#612): los objetos se borran con `PrivateObjectStore`, que solo
 * admite claves bajo el prefijo del centro en curso. Con una clave ajena
 * (`OPEN-CORE-71` = A) ese objeto no se borra y la fila no se modifica; los
 * objetos propios se purgan igual y el trabajo termina fallando para que
 * quede en `failed_jobs`.
 */
class PurgeImportArtifacts implements ShouldQueue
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

        $cutoff = now()->subDays((int) config('core.import_retention_days'));

        $foreign = 0;
        $failed = 0;

        UserImport::query()
            ->where('created_at', '<', $cutoff)
            ->where(function ($query): void {
                $query->whereNotNull('source_object_key')->orWhereNotNull('report_object_key');
            })
            ->get()
            ->each(function (UserImport $import) use ($objects, &$foreign, &$failed): void {
                $intact = false;

                foreach (['source_object_key', 'report_object_key'] as $column) {
                    $objectKey = $import->{$column};

                    if ($objectKey === null) {
                        continue;
                    }

                    try {
                        $objects->delete($objectKey);
                    } catch (ForeignObjectKeyException) {
                        Log::error('Purga de importaciones: clave de objeto ajena al centro; no se borra.', [
                            'tenant_id' => $this->tenantId,
                            'user_import' => $import->public_id,
                            'column' => $column,
                        ]);
                        $intact = true;
                        $foreign++;
                    } catch (ObjectDeletionFailedException) {
                        // Las columnas se conservan: la siguiente pasada lo reintenta (issue #912).
                        $intact = true;
                        $failed++;
                    }
                }

                if (! $intact) {
                    $import->update(['source_object_key' => null, 'report_object_key' => null]);
                }
            });

        if ($foreign > 0) {
            throw new RuntimeException("Purga de importaciones: {$foreign} clave(s) de objeto ajena(s) al centro.");
        }

        if ($failed > 0) {
            throw new RuntimeException("Purga de importaciones: {$failed} objeto(s) sin borrar en el almacén.");
        }
    }
}
