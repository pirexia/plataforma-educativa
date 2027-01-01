<?php

namespace App\Modules\Core\Infrastructure\Jobs;

use App\Modules\Core\Application\BrandingAssetKind;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Support\Files\ObjectDeletionFailedException;
use App\Support\Files\TenantObjectStore;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use LogicException;
use RuntimeException;

/**
 * funcional.md §4.2 paso 5, operacion.md §4/§6: el activo anterior no se
 * borra en la petición de subida (purga diferida 24h), para que un fallo
 * de escritura no deje al centro sin logo. Este trabajo borra los objetos
 * de las áreas `branding/{kind}` del centro en curso que ya no están
 * referenciados por `tenant_settings` y llevan más de 24h huérfanos.
 */
class PurgeOrphanBrandingAssets implements ShouldQueue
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

    public function handle(TenantObjectStore $objects, TenantContext $tenant): void
    {
        // `RN-STO-08`: el contexto lo fija el mecanismo de colas; se comprueba antes de borrar nada (`INV-001`).
        if (! $tenant->hasTenant() || $tenant->tenantId() !== $this->tenantId) {
            throw new LogicException('El contexto de centro del trabajo no coincide con el centro que debía purgar.');
        }

        $settings = TenantSetting::query()->first();
        $referenced = array_filter([
            $settings?->logo_object_key,
            $settings?->favicon_object_key,
            $settings?->login_background_object_key,
        ]);

        $cutoff = now()->subDay()->getTimestamp();
        $failed = 0;

        foreach (BrandingAssetKind::cases() as $kind) {
            foreach ($objects->keysIn("branding/{$kind->value}") as $objectKey) {
                if (in_array($objectKey, $referenced, true) || $objects->lastModified($objectKey) >= $cutoff) {
                    continue;
                }

                try {
                    $objects->delete($objectKey);
                } catch (ObjectDeletionFailedException) {
                    // La siguiente pasada lo reintenta (issue #912).
                    $failed++;
                }
            }
        }

        if ($failed > 0) {
            throw new RuntimeException("Purga de activos de marca: {$failed} objeto(s) sin borrar en el almacén.");
        }
    }
}
