<?php

namespace App\Modules\Auth\Infrastructure\Jobs;

use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * operacion.md §4, §4.1, datos.md §A.9: retención de
 * `AUTH_LOGIN_ATTEMPT_RETENTION_DAYS` (90 por defecto). Borrado **físico**
 * con el rol `plataforma_purge` (ADR-100, #457): `tenantTableAppendOnly()`
 * revoca `DELETE` a `plataforma_app` y a `plataforma_platform`.
 *
 * El worker de colas fija el `tenant_id` en la conexión por defecto
 * (`pgsql`) al procesar el job, pero **no** en `pgsql_purge`: la RLS de esta
 * tabla también se aplica a ese rol. Sin propagar el GUC, el `DELETE`
 * correría sin error y sin borrar nada (`operacion.md §9`).
 */
class PurgeLoginAttempts implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
    ) {
        $this->onQueue('auth-maintenance');
    }

    public function handle(TenantContext $tenantContext): void
    {
        $tenantContext->applyToConnection('pgsql_purge');

        $retentionDays = (int) config('auth-local.login_attempt_retention_days');

        DB::connection('pgsql_purge')->table('login_attempts')
            ->where('tenant_id', $this->tenantId)
            ->where('attempted_at', '<', now()->subDays($retentionDays))
            ->delete();
    }
}
