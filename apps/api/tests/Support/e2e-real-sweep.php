<?php

/**
 * Barrido de fotografías de alumno para los E2E contra la API real (issue #1052, `REQ-ALUM-001`, #606). No es un test ni código
 * de aplicación. Uso (dentro del contenedor de la API):
 *   E2E_ALLOW_DESTRUCTIVE=1 php tests/Support/e2e-real-sweep.php <slug> put          # deja un objeto huérfano y escribe su clave
 *   E2E_ALLOW_DESTRUCTIVE=1 php tests/Support/e2e-real-sweep.php <slug> exists <clave>
 *   E2E_ALLOW_DESTRUCTIVE=1 php tests/Support/e2e-real-sweep.php <slug> sweep        # `alum:purge-orphan-photos` con 8 días más
 *
 * El plazo de gracia son días y la fecha de un objeto la pone el almacén, así que `sweep` adelanta el reloj del proceso y
 * ejecuta el trabajo en el propio proceso (cola `sync`) contra el almacén real.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use App\Modules\Alum\Application\StudentPhotoService;
use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

$slug = $argv[1] ?? '';
$action = $argv[2] ?? '';
$key = $argv[3] ?? '';

if (preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $slug) !== 1 || ! in_array($action, ['put', 'exists', 'sweep'], true)) {
    fwrite(STDERR, "Uso: php tests/Support/e2e-real-sweep.php <slug> put|exists <clave>|sweep\n");
    exit(2);
}

if (getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-sweep aborta: falta E2E_ALLOW_DESTRUCTIVE=1.\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(['local', 'testing'])) {
    fwrite(STDERR, "e2e-real-sweep aborta: entorno «{$app->environment()}», se esperaba local/testing.\n");
    exit(2);
}

$tenant = Tenant::findBySlug($slug);

if ($tenant === null) {
    fwrite(STDERR, "e2e-real-sweep aborta: no existe el centro «{$slug}».\n");
    exit(2);
}

if ($action === 'sweep') {
    config(['queue.default' => 'sync']);
    Carbon::setTestNow(now()->addDays(8));
    echo json_encode(['exit' => Artisan::call('alum:purge-orphan-photos')]), "\n";
    exit(0);
}

echo json_encode(app(TenantContext::class)->runFor($tenant->id, function () use ($action, $key): array {
    $store = app(PrivateObjectStore::class);

    return $action === 'put'
        ? ['key' => $store->put(StudentPhotoService::AREA, 'huerfano sintetico', 'jpg')]
        : ['exists' => $store->exists($key)];
})), "\n";
