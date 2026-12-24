<?php

namespace Tests\Support\Seed\Console;

use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolutionCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\SeedGuards;
use Tests\Support\Seed\SeedGuardViolation;
use Tests\Support\Seed\SeedRunStore;

/**
 * REQ-SEED `api.md §4`, `RN-SEED-40` a `-43` y `-47`: purga de un centro generado. La orquesta
 * `infra/tools/demo-purge.sh`: este comando comprueba las tres marcas y la confirmación y borra los objetos (primera
 * fase); el guion borra las filas con el superusuario del contenedor de desarrollo, que la aplicación no tiene ni debe
 * tener; `--finish` borra la fila del centro y su caché y anota la purga. Las dos fases repiten las mismas comprobaciones.
 *
 * Los objetos se borran por `PrivateObjectStore`, dentro del contexto del centro, área por área (decisión del usuario del
 * 2026-12-24: sin esperar a `S-2`).
 */
final class DemoPurgeCommand extends Command
{
    /** Primer segmento de todas las claves que la aplicación escribe bajo el prefijo de un centro. */
    public const OBJECT_AREAS = ['alum', 'branding', 'calif-report-cards', 'exports', 'fam-unit', 'imports'];

    protected $signature = 'demo:purge {tenant} {--confirm=} {--finish} {--report=}';

    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('seed.command.purge'));
    }

    public function handle(SeedRunStore $store, TenantContext $context, PrivateObjectStore $objects): int
    {
        try {
            (new SeedGuards)->assertCanRun();
        } catch (SeedGuardViolation $violation) {
            $this->error($violation->getMessage());

            return self::INVALID;
        }

        $slug = (string) $this->argument('tenant');

        if ($this->option('confirm') !== $slug) {
            $this->error(__('seed.error.purge_confirm', ['tenant' => $slug]));

            return self::INVALID;
        }

        $tenant = $store->table('tenants')->where('slug', $slug)->first(['id', 'slug', 'is_synthetic']);
        $record = $tenant === null ? null : $store->table('seed_run_tenants')
            ->where('affected_tenant_id', $tenant->id)->where('tenant_slug', $tenant->slug)->first();

        // `RN-SEED-40`: las tres a la vez.
        if ($record === null || ! $tenant->is_synthetic || ! str_starts_with($slug, 'demo-') || DemoProfile::tryFrom($slug) === null) {
            $this->error(__('seed.error.purge_not_generated', ['tenant' => $slug]));

            return self::INVALID;
        }

        if ($store->table('seed_runs')->whereIn('status', ['pendiente', 'en_curso'])->exists()) {
            $this->error(__('seed.error.purge_run_active'));

            return self::INVALID;
        }

        $tenantId = (int) $tenant->id;

        // El rastro del backoffice (solo anexar) apunta al centro con clave ajena: un centro tocado desde allí no se puede
        // retirar, y hay que saberlo antes de borrar nada.
        foreach (['admin_action_logs', 'tenant_lifecycle_events'] as $table) {
            if ($store->table($table)->where('affected_tenant_id', $tenantId)->exists()) {
                $this->error(__('seed.error.purge_backoffice_trace', ['tenant' => $slug]));

                return self::INVALID;
            }
        }

        if (! $this->option('finish')) {
            $deleted = $context->runFor($tenantId, function () use ($objects): int {
                $deleted = 0;

                foreach ($this->objectKeys($objects) as $key) {
                    $objects->delete($key);
                    $deleted++;
                }

                return $deleted;
            });

            // Contrato con `demo-purge.sh`: la base que acaba de comprobarse es la que el guion debe tocar.
            $this->line("TENANT_ID={$tenantId}");
            $this->line('DATABASE='.DB::connection()->getDatabaseName());
            $this->line("OBJECTS={$deleted}");

            return self::SUCCESS;
        }

        // Las tablas de negocio no tienen clave ajena que impida borrar el centro con datos dentro, y el disco no lanza al
        // fallar un borrado: se comprueban filas y objetos antes, mientras aún existe el prefijo del centro (`RN-SEED-43`).
        if ($context->runFor($tenantId, fn (): bool => $this->hasRows($tenantId) || $this->objectKeys($objects) !== [])) {
            $this->error(__('seed.error.purge_rows_left', ['tenant' => $slug]));

            return self::FAILURE;
        }

        return $this->finish($store, $record, $tenantId, $slug);
    }

    private function finish(SeedRunStore $store, object $record, int $tenantId, string $slug): int
    {
        $report = json_decode((string) $this->option('report'), true);

        DB::connection('pgsql_platform')->transaction(function () use ($store, $record, $tenantId, $report): void {
            $store->table('tenants')->where('id', $tenantId)->delete();
            $store->table('seed_run_tenants')->where('id', $record->id)->update([
                'status' => 'purgado', 'purged_at' => now(), 'updated_at' => now(),
                'purge_report' => json_encode((object) (is_array($report) ? $report : []), JSON_THROW_ON_ERROR),
            ]);

            if (! $store->table('seed_run_tenants')->where('seed_run_id', $record->seed_run_id)->where('status', '<>', 'purgado')->exists()) {
                $store->table('seed_runs')->where('id', $record->seed_run_id)->update(['status' => 'purgada', 'updated_at' => now()]);
            }
        });

        TenantResolutionCache::forget($slug);
        $this->forgetCache($tenantId);
        $this->line(__('seed.output.purged', ['tenant' => $slug]));

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function objectKeys(PrivateObjectStore $objects): array
    {
        return array_merge(...array_map($objects->keysUnder(...), self::OBJECT_AREAS));
    }

    /** Si queda alguna fila del centro en las tablas que el rol de la aplicación puede leer (el guion mira todas antes). */
    private function hasRows(int $tenantId): bool
    {
        $tables = DB::select("SELECT c.relname FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
            WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND NOT c.relispartition AND left(c.relname, 5) <> 'seed_'
              AND has_table_privilege(c.oid, 'SELECT')");

        foreach ($tables as $table) {
            if (DB::table($table->relname)->where('tenant_id', $tenantId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Claves `t<id>:…` del centro (`ADR-033 §9`); solo Redis, el único almacén de caché que las conserva. */
    private function forgetCache(int $tenantId): void
    {
        if (config('cache.default') !== 'redis') {
            return;
        }

        $redis = Redis::connection(config('cache.stores.redis.connection'));
        $prefix = (string) config('database.redis.options.prefix');

        foreach ($redis->keys("t{$tenantId}:*") as $key) {
            $redis->del(str_starts_with($key, $prefix) ? substr($key, strlen($prefix)) : $key);
        }
    }
}
