<?php

/**
 * Semilla de plataforma del E2E real del backoffice (`REQ-BO-007`, `interfaz.md §5.1`, `OPEN-BO-UI-04` A). Solo desarrollo y E2E:
 * la lógica y la negativa en staging/producción están en `tests/Support/E2ePlatformSeed.php`.
 *
 * Uso (donde esté la base de la API):
 *   E2E_ALLOW_DESTRUCTIVE=1 php tests/Support/e2e-real-platform.php setup|teardown|failed-job <slug>
 *
 * `setup` imprime una línea JSON con correos, contraseñas, secretos TOTP, el token de la invitación pendiente y `backoffice_host`.
 * `failed-job` inserta un trabajo fallido sintético de un centro `e2e-bo-…` e imprime su `uuid`.
 * `E2E_PLATFORM_CIDRS` (lista separada por comas) sustituye a los orígenes permitidos por defecto.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\E2ePlatformSeed;

$mode = $argv[1] ?? '';

if (! in_array($mode, ['setup', 'teardown', 'failed-job'], true)) {
    fwrite(STDERR, "Uso: php tests/Support/e2e-real-platform.php setup|teardown|failed-job <slug>\n");
    exit(2);
}

if (getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-platform aborta: falta E2E_ALLOW_DESTRUCTIVE=1.\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

// Primera negativa antes de arrancar Laravel (fuera de local/testing otras guardas de arranque abortan antes de llegar aquí, y una
// excepción no capturada en este punto termina con código 0). La segunda, tras arrancar, cubre el entorno leído de `.env`.
$declared = getenv('APP_ENV');

if (is_string($declared) && $declared !== '' && ! in_array($declared, ['local', 'testing'], true)) {
    fwrite(STDERR, "e2e-real-platform aborta: entorno «{$declared}», la semilla de plataforma solo corre en local/testing.\n");
    exit(2);
}

try {
    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $exception) {
    fwrite(STDERR, "e2e-real-platform aborta al arrancar: {$exception->getMessage()}\n");
    exit(2);
}

$database = DB::connection('pgsql_platform')->selectOne('select current_database() as name')->name;
$reason = E2ePlatformSeed::refusalReason((string) $app->environment(), $database);

if ($reason !== null) {
    fwrite(STDERR, "e2e-real-platform aborta: {$reason}.\n");
    exit(2);
}

try {
    if ($mode === 'teardown') {
        E2ePlatformSeed::teardown();
        echo json_encode(['outcome' => 'removed']), "\n";
        exit(0);
    }

    if ($mode === 'failed-job') {
        echo json_encode(['uuid' => E2ePlatformSeed::insertFailedJob($argv[2] ?? '')]), "\n";
        exit(0);
    }

    $cidrs = array_values(array_filter(array_map('trim', explode(',', (string) getenv('E2E_PLATFORM_CIDRS')))));
    $result = E2ePlatformSeed::setup($cidrs === [] ? E2ePlatformSeed::DEFAULT_CIDRS : $cidrs);
} catch (Throwable $exception) {
    fwrite(STDERR, "e2e-real-platform falla: {$exception->getMessage()}\n");
    exit(1);
}

echo json_encode(['backoffice_host' => config('backoffice.host'), ...$result]), "\n";
