<?php

namespace Tests\Support\Seed;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Estado de las ejecuciones (`seed_runs`, `seed_run_tenants`): tablas de plataforma, solo accesibles por
 * `pgsql_platform`.
 */
final class SeedRunStore
{
    private const ACTIVE = ['pendiente', 'en_curso'];

    public function table(string $table): Builder
    {
        return DB::connection('pgsql_platform')->table($table);
    }

    public function find(string $publicId): ?object
    {
        return $this->table('seed_runs')->where('public_id', $publicId)->first();
    }

    public function isActive(int $runId): bool
    {
        return $this->table('seed_runs')->where('id', $runId)->whereIn('status', self::ACTIVE)->exists();
    }

    /** `false` si un `--resume` o `--run` posterior abrió otra generación. */
    public function isGeneration(int $runId, int $generation): bool
    {
        return $this->table('seed_runs')->where('id', $runId)->where('generation', $generation)->exists();
    }

    public function markRunning(int $runId): void
    {
        $this->table('seed_runs')->where('id', $runId)->where('status', 'pendiente')
            ->update(['status' => 'en_curso', 'updated_at' => now()]);
    }

    /** Cierra los centros terminados y, si lo están todos, la ejecución con su huella. Idempotente. */
    public function finalize(int $runId): void
    {
        DB::connection('pgsql_platform')->transaction(function () use ($runId): void {
            $run = $this->table('seed_runs')->where('id', $runId)->lockForUpdate()->first();

            if ($run === null || ! in_array($run->status, self::ACTIVE, true)) {
                return;
            }

            $tenants = $this->table('seed_run_tenants')->where('seed_run_id', $runId)->orderBy('profile_key')->get();
            $blocks = $this->table('seed_run_blocks')->whereIn('seed_run_tenant_id', $tenants->pluck('id'))
                ->orderBy('block_code')->get()->groupBy('seed_run_tenant_id');
            $prints = [];
            $allDone = $tenants->isNotEmpty();

            foreach ($tenants as $tenant) {
                $own = $blocks->get($tenant->id, collect());
                $done = $own->isNotEmpty() && $own->every(fn (object $b): bool => in_array($b->status, ['completado', 'omitido'], true));
                $allDone = $allDone && $done;

                if ($done) {
                    $this->table('seed_run_tenants')->where('id', $tenant->id)->update(['status' => 'completado', 'updated_at' => now()]);
                }

                foreach ($own as $block) {
                    $prints[] = [$tenant->profile_key, $block->block_code, $block->block_fingerprint];
                }
            }

            if (! $allDone) {
                return;
            }

            // `funcional.md §3.1` paso 8: si el verificador de la convención sintética no pasa, la ejecución queda `fallida`.
            $violations = app(RunVerifier::class)->violations($run, $tenants, $blocks);

            $this->table('seed_runs')->where('id', $runId)->update([
                'status' => $violations === [] ? 'completada' : 'fallida', 'verifier_passed' => $violations === [],
                'fingerprint' => Fingerprint::of($prints),
                'error_summary' => $violations === [] ? null : implode('; ', array_slice($violations, 0, 20)),
                'finished_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function markFailed(int $runId, ?int $tenantId, string $summary): void
    {
        if ($tenantId !== null) {
            $this->table('seed_run_tenants')->where('seed_run_id', $runId)->where('affected_tenant_id', $tenantId)
                ->update(['status' => 'fallido', 'updated_at' => now()]);
        }

        $this->table('seed_runs')->where('id', $runId)->whereIn('status', self::ACTIVE)->update([
            'status' => 'fallida', 'error_summary' => $summary, 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }
}
