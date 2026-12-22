<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Domain\Models\UserImport;
use App\Support\Files\ForeignObjectKeyException;
use App\Support\Files\PrivateObjectStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * operacion.md §4/§5, `RN-CORE-21`, `CA-CORE-035`: el CSV fuente y el
 * informe de errores contienen datos personales de todo el personal del
 * centro. Se purgan los **objetos**, no la fila: `user_imports` conserva
 * el registro de que hubo una importación (datos.md §A.9).
 *
 * `INV-001` (#612): los objetos se borran con `PrivateObjectStore`, que solo
 * admite claves bajo el prefijo del centro en curso. Una clave ajena no se
 * borra ni se anula su columna; el resto se sigue purgando.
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

    public function handle(PrivateObjectStore $objects): void
    {
        $cutoff = now()->subDays((int) config('core.import_retention_days'));

        UserImport::query()
            ->where('created_at', '<', $cutoff)
            ->where(function ($query): void {
                $query->whereNotNull('source_object_key')->orWhereNotNull('report_object_key');
            })
            ->get()
            ->each(function (UserImport $import) use ($objects): void {
                $purged = [];

                foreach (['source_object_key', 'report_object_key'] as $column) {
                    $objectKey = $import->{$column};

                    if ($objectKey === null) {
                        continue;
                    }

                    try {
                        $objects->delete($objectKey);
                        $purged[$column] = null;
                    } catch (ForeignObjectKeyException) {
                        Log::error('Purga de importaciones: clave de objeto ajena al centro; no se borra.', [
                            'tenant_id' => $this->tenantId,
                            'user_import' => $import->public_id,
                            'column' => $column,
                        ]);
                    }
                }

                if ($purged !== []) {
                    $import->update($purged);
                }
            });
    }
}
