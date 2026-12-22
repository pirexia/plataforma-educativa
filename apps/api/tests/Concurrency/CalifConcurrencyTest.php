<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\CalifTestHelpers as Calif;

/**
 * Concurrencia REAL de REQ-CALIF (1.16-a): `CA-CALIF-003` (`RN-CALIF-11`) y la carrera entre el alta de un período de
 * evaluación y el borrado de su período lectivo (`RN-CALIF-14`, `INV-015`). Dos procesos PHP, cada uno con su conexión, y
 * un bloqueo de tabla retenido por el test para que la carrera sea determinista (mismo método que `AcadConcurrencyTest`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function califPdo(): PDO
{
    $cfg = config('database.connections.pgsql_owner');

    return new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/** @return array{process: resource, output: string} */
function califSpawn(array $s, string $operation, string ...$args): array
{
    $output = tempnam(sys_get_temp_dir(), 'calif-');
    $process = proc_open(
        [PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/calif-worker.php', (string) $s['tenant']->id, $s['admin']->public_id, $operation, ...$args],
        [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
        $pipes,
    );
    fclose($pipes[0]);

    return ['process' => $process, 'output' => $output];
}

/** @param  list<array{process: resource, output: string}>  $children */
function califWaitBlocked(int $count, array $children): void
{
    $statement = califPdo()->prepare("select count(*) from pg_locks where not granted and locktype in ('relation', 'transactionid', 'tuple')");
    $deadline = microtime(true) + 60;

    while (true) {
        $statement->execute();

        if ((int) $statement->fetchColumn() === $count) {
            return;
        }

        foreach ($children as $child) {
            if (! proc_get_status($child['process'])['running']) {
                throw new RuntimeException('Un proceso hijo terminó antes de bloquearse: '.file_get_contents($child['output']));
            }
        }

        if (microtime(true) > $deadline) {
            throw new RuntimeException("No hay {$count} sesiones bloqueadas tras 60 s.");
        }

        usleep(20_000);
    }
}

/**
 * @param  array{process: resource, output: string}  $child
 * @return array<string, mixed>
 */
function califCollect(array $child): array
{
    $deadline = microtime(true) + 60;

    while (proc_get_status($child['process'])['running']) {
        if (microtime(true) > $deadline) {
            proc_terminate($child['process'], 9);
            throw new RuntimeException('El proceso hijo no terminó en 60 s.');
        }

        usleep(20_000);
    }

    proc_close($child['process']);
    $raw = trim((string) file_get_contents($child['output']));
    @unlink($child['output']);
    $lines = explode("\n", $raw);
    $decoded = json_decode((string) end($lines), true);

    expect($decoded)->toBeArray("Salida inesperada del proceso hijo: {$raw}");

    return $decoded;
}

function califLivePeriods(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('evaluation_periods')->whereNull('deleted_at')->count());
}

test('CA-CALIF-003 RN-CALIF-11: dos altas simultáneas sobre el mismo período lectivo dejan una y la otra es 422 evaluation_period_exists, nunca 500', function (): void {
    $s = Calif::config('calif-conc-unique');
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table evaluation_periods in share row exclusive mode');

    $a = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);
    $b = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);

    try {
        califWaitBlocked(2, [$a, $b]);
    } finally {
        $holder->rollBack();
    }

    $results = [califCollect($a), califCollect($b)];
    usort($results, fn (array $x, array $y): int => $x['outcome'] <=> $y['outcome']);

    expect($results)->toBe([
        ['outcome' => 'api_error', 'status' => 422, 'code' => 'calif.validation.evaluation_period_exists'],
        ['outcome' => 'ok'],
    ])->and(califLivePeriods($s))->toBe(1);
});

test('RN-CALIF-14: borrar el período lectivo mientras se crea su período de evaluación espera y queda vetado, sin interbloqueo', function (): void {
    $s = Calif::config('calif-conc-veto');
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table evaluation_periods in share row exclusive mode');

    $create = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);

    try {
        califWaitBlocked(1, [$create]);
        $delete = califSpawn($s, 'delete-academic-period', $s['t1']);
        califWaitBlocked(2, [$create, $delete]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($create))->toBe(['outcome' => 'ok'])
        ->and(califCollect($delete))->toMatchArray(['outcome' => 'api_error', 'status' => 409])
        ->and(califLivePeriods($s))->toBe(1);
});
