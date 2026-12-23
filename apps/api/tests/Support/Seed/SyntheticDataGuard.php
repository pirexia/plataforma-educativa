<?php

namespace Tests\Support\Seed;

use Illuminate\Support\Facades\DB;

/**
 * REQ-SEED `RN-SEED-03`, `CA-SEED-004`: el generador se niega si existe al menos un centro sin la marca de sintético.
 * Cuenta también los borrados lógicamente (sus datos siguen en la base). Consulta por la conexión de plataforma, que
 * ve todos los centros; si no se puede leer, la excepción de la base detiene la ejecución (falla en cerrado).
 */
final class SyntheticDataGuard
{
    /** @throws SeedGuardViolation */
    public function assert(): void
    {
        $slugs = DB::connection('pgsql_platform')->table('tenants')
            ->where('is_synthetic', false)
            ->orderBy('slug')
            ->pluck('slug')
            ->all();

        if ($slugs !== []) {
            throw new SeedGuardViolation(__('seed.guard.non_synthetic', [
                'count' => count($slugs),
                'slugs' => implode(', ', $slugs),
            ]), 'seed.guard.non_synthetic');
        }
    }
}
