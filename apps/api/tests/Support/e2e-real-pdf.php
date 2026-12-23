<?php

/**
 * Soporte de `pdf-pila-real` (`apps/web/e2e/pdf-pila-real.spec.ts`, REQ-CALIF-002, CA-PDF-006 y -009). No es un test ni
 * código de aplicación. Se ejecuta en el contenedor de la API, sobre un centro sintético ya preparado con
 * `e2e-real-tenant.php setup <slug>`. Datos sintéticos (ADR-030).
 *
 *   php tests/Support/e2e-real-pdf.php dispatch <slug> <ok|externo|ping> <token> <marcador> <cola>
 *   php tests/Support/e2e-real-pdf.php result   <slug> <token>      # JSON; {"status":"pending"} si aún no hay resultado
 *   php tests/Support/e2e-real-pdf.php cleanup  <slug> <token>...   # borra objetos y trabajos fallidos de esos tokens
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\Pdf\PdfPilaRealJob;

if (getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-pdf aborta: falta E2E_ALLOW_DESTRUCTIVE=1.\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! in_array($app->environment(), ['local', 'testing'], true)) {
    fwrite(STDERR, "e2e-real-pdf aborta: entorno «{$app->environment()}».\n");
    exit(2);
}

[, $command, $slug] = array_pad($argv, 3, '');
$tenantId = (int) DB::connection('pgsql_platform')->table('tenants')->where('slug', $slug)->value('id');

if ($tenantId === 0) {
    fwrite(STDERR, "e2e-real-pdf aborta: no existe el centro «{$slug}».\n");
    exit(2);
}

$context = app(TenantContext::class);

if ($command === 'dispatch') {
    [$kind, $token, $marker, $queue] = array_pad(array_slice($argv, 3), 4, '');
    PdfPilaRealJob::dispatch($tenantId, $token, $kind, $marker)->onQueue($queue);
    echo json_encode(['dispatched' => $token]), "\n";
    exit(0);
}

if ($command === 'result') {
    $context->runFor($tenantId, function () use ($argv): void {
        $result = Cache::get(PdfPilaRealJob::cacheKey($argv[3]), ['status' => 'pending']);

        if (isset($result['key'])) {
            $stored = app(PrivateObjectStore::class)->get($result['key']);
            $result['stored_sha256'] = $stored === null ? null : hash('sha256', $stored);
            $result['stored_magic'] = $stored === null ? null : substr($stored, 0, 5);
        }

        echo json_encode($result), "\n";
    });
    exit(0);
}

if ($command === 'cleanup') {
    $context->runFor($tenantId, function () use ($argv): void {
        foreach (array_slice($argv, 3) as $token) {
            // Con un token vacío, el `like` de abajo borraría todos los `failed_jobs` (#1009).
            if (preg_match('/^t[0-9a-f]{16}$/', $token) !== 1) {
                fwrite(STDERR, "Token no válido.\n");
                exit(2);
            }

            $key = Cache::get(PdfPilaRealJob::cacheKey($token))['key'] ?? null;

            if ($key !== null) {
                app(PrivateObjectStore::class)->delete($key);
            }

            Cache::forget(PdfPilaRealJob::cacheKey($token));
            // El rol de la aplicación solo inserta en `failed_jobs`.
            DB::connection('pgsql_owner')->table('failed_jobs')->where('payload', 'like', "%{$token}%")->delete();
        }
    });
    echo json_encode(['cleaned' => true]), "\n";
    exit(0);
}

fwrite(STDERR, "Uso: php tests/Support/e2e-real-pdf.php dispatch|result|cleanup <slug> ...\n");
exit(2);
