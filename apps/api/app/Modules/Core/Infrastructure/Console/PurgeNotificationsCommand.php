<?php

namespace App\Modules\Core\Infrastructure\Console;

use App\Modules\Core\Infrastructure\Jobs\PurgeExpiredNotifications;
use App\Support\Tenancy\PlatformAccessPurpose;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * REQ-CORE-007, `OPEN-079-09`: despacha la purga de avisos y entregas de cada
 * centro a la cola `core-maintenance`. La retención de 12 meses obliga también
 * con el centro suspendido, en baja o eliminado sin purga física (#1003): por
 * eso no usa `RunsPerTenant`, que solo recorre los activos. Programado a diario desde
 * `routes/console.php`; sin planificador desplegado (#453), a mano.
 */
class PurgeNotificationsCommand extends Command
{
    protected $signature = 'core:purge-notifications';

    protected $description = 'Despacha la purga por retención de avisos y entregas (REQ-CORE-007) para cada tenant, sea cual sea su estado';

    public function handle(TenantContext $context): int
    {
        $tenantIds = $context->runAsPlatform(
            PlatformAccessPurpose::Mantenimiento,
            // Los purgados físicamente ya no tienen fila; los borrados lógicamente sí conservan sus datos.
            fn () => Tenant::withTrashed()->orderBy('id')->pluck('id')->all()
        );

        foreach ($tenantIds as $tenantId) {
            $context->runFor($tenantId, function () use ($tenantId): void {
                PurgeExpiredNotifications::dispatch($tenantId);
            });
        }

        return self::SUCCESS;
    }
}
