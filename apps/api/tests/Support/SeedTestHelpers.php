<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\CommittedTenantRows;

/*
 * REQ-SEED: ayudantes compartidos por los tests del generador. Confirma transacciones en tres conexiones, así que cada
 * test limpia lo confirmado (primero `pgsql`, después `pgsql_platform`).
 */

function seedReset(int $floor): void
{
    $platform = DB::connection('pgsql_platform');
    CommittedTenantRows::purgeAbove($floor);
    $platform->table('seed_run_tenants')->delete();
    $platform->table('seed_runs')->delete();
    $platform->table('tenants')->delete();
    DB::table('jobs')->delete();
    DB::connection('pgsql_owner')->table('failed_jobs')->delete();
}

/** @return array{0: int, 1: string} código de salida y salida */
function seedCommand(array $options = []): array
{
    // Con un búfer propio: `platform:sync-registry`, que el generador invoca, sustituye a `Artisan::output()`.
    $output = new BufferedOutput;
    $code = Artisan::call('demo:seed', $options, $output);

    return [$code, $output->fetch()];
}
