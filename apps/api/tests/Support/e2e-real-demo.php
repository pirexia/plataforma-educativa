<?php

/**
 * Soporte del E2E real del generador de datos sintéticos (`REQ-SEED`, `apps/web/scripts/e2e-real-demo.sh`). No es un test
 * ni código de aplicación.
 *
 * Uso (dentro del contenedor de la API):
 *   php tests/Support/e2e-real-demo.php teardown      # retira los centros `demo-*` generados; imprime sus tenant_id
 *   php tests/Support/e2e-real-demo.php real-on|real-off  # crea/retira un centro SIN marca de sintético (CA-SEED-004)
 *   php tests/Support/e2e-real-demo.php count         # centros `demo-*` existentes
 *
 * Mismas salvaguardas que `e2e-real-tenant.php`. `teardown` solo retira un centro con las TRES marcas de `RN-SEED-40`
 * (sintético, slug `demo-` y registrado en `seed_run_tenants`); las filas con `tenant_id` las purga después el guion de
 * shell (`lib/e2e-purge.sh`).
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const E2E_REAL_SLUG = 'e2e-real-noseed';
const E2E_REAL_NAME = 'Centro ficticio e2e sin marca (CA-SEED-004)';

$mode = $argv[1] ?? '';

if (! in_array($mode, ['teardown', 'real-on', 'real-off', 'count'], true) || getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-demo: modo no válido o falta E2E_ALLOW_DESTRUCTIVE=1.\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->selectOne('select current_database() as name')->name;

if (! in_array($app->environment(), ['local', 'testing'], true) || ! in_array($database, ['plataforma', 'plataforma_test'], true)) {
    fwrite(STDERR, "e2e-real-demo aborta: entorno «{$app->environment()}» y base «{$database}».\n");
    exit(2);
}

$platform = DB::connection('pgsql_platform');

if ($mode === 'real-on') {
    Tenant::query()->forceCreate(['slug' => E2E_REAL_SLUG, 'name' => E2E_REAL_NAME, 'status' => TenantStatus::Activo, 'is_synthetic' => false]);
    Cache::forget('tenant-resolution:'.E2E_REAL_SLUG);
    exit(0);
}

if ($mode === 'real-off') {
    // Sin usuarios ni datos: solo la fila, y solo la que creó este guion.
    $platform->table('tenants')->where('slug', E2E_REAL_SLUG)->where('name', E2E_REAL_NAME)->delete();
    Cache::forget('tenant-resolution:'.E2E_REAL_SLUG);
    exit(0);
}

if ($mode === 'count') {
    echo $platform->table('tenants')->where('slug', 'like', 'demo-%')->count(), "\n";
    exit(0);
}

$tenants = $platform->table('tenants')->where('slug', 'like', 'demo-%')->where('is_synthetic', true)
    ->whereExists(fn ($query) => $query->from('seed_run_tenants')
        ->whereColumn('seed_run_tenants.affected_tenant_id', 'tenants.id')
        ->whereColumn('seed_run_tenants.tenant_slug', 'tenants.slug'))
    ->get(['id', 'slug']);

// Una ejecución interrumpida dejaría el cerrojo tomado: se cierra la activa (solo desarrollo).
$platform->table('seed_runs')->whereIn('status', ['pendiente', 'en_curso'])
    ->update(['status' => 'fallida', 'finished_at' => now(), 'updated_at' => now()]);

foreach ($tenants as $tenant) {
    $platform->table('tenants')->where('id', $tenant->id)->delete();
    Cache::forget("tenant-resolution:{$tenant->slug}");
    echo $tenant->id, "\n";
}
