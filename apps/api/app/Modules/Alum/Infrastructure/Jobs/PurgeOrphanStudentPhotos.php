<?php

namespace App\Modules\Alum\Infrastructure\Jobs;

use App\Modules\Alum\Application\StudentPhotoService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use LogicException;

/**
 * REQ-ALUM-001, INV-008 (#606): borra del *bucket* los objetos de fotografías de alumno de un centro que no tienen fila viva
 * (el borrado tras confirmar la sustitución o la baja falló, o la fila se dio de baja antes de que se borrara el objeto) y
 * superan el plazo de gracia `alum.photo.orphan_grace_days`, que protege las subidas en curso. Mismo patrón y misma
 * comprobación de centro que `PurgeOrphanPickupPhotos` (`INV-001`).
 */
class PurgeOrphanStudentPhotos implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
    ) {
        $this->onQueue('default');
    }

    public function handle(StudentPhotoService $photos, TenantContext $tenant): void
    {
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro que debía barrer.');
        }

        $photos->purgeOrphanObjects(max(1, (int) config('alum.photo.orphan_grace_days', 7)));
    }
}
