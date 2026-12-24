<?php

use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\CommittedTenantRows;
use Tests\Support\Seed\Console\DemoPurgeCommand;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED `demo:purge` (`CA-SEED-045`, `-047`, `-048`, `-054`). El borrado de filas lo hace el guion de shell con el
 * superusuario (E2E real, `CA-SEED-046`); aquí lo sustituye `CommittedTenantRows`.
 */

// Sale de la transacción envolvente: el generador confirma en tres conexiones.
beforeEach(function () {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
    Storage::fake((string) (config('files.disk') ?: config('filesystems.default')));
});

afterEach(function () {
    config(['app.env' => 'testing']);
    app(TenantContext::class)->leave();
    seedReset(0);
});

/** @return array{0: int, 1: string} */
function purgeCommand(string $slug, array $options = []): array
{
    $output = new BufferedOutput;
    $code = Artisan::call('demo:purge', ['tenant' => $slug, '--confirm' => $slug, ...$options], $output);

    return [$code, $output->fetch()];
}

function seedOneDemo(): array
{
    return seedCommand(['--profiles' => 'demo-privado', '--seed' => '4242', '--blocks' => 'centros,curso,personal', '--sync' => true]);
}

it('CA-SEED-045: se niega sin confirmación o sin las tres marcas y no borra nada', function () {
    seedOneDemo();
    $platform = DB::connection('pgsql_platform');
    $tenant = $platform->table('tenants')->where('slug', 'demo-privado')->first();

    expect(purgeCommand('demo-privado', ['--confirm' => 'demo-publico'])[0])->toBe(2)
        ->and(purgeCommand('demo-publico')[0])->toBe(2);

    // Sin registro en `seed_run_tenants`.
    $platform->table('seed_run_tenants')->update(['tenant_slug' => 'demo-otro']);

    expect(purgeCommand('demo-privado')[0])->toBe(2)
        ->and($platform->table('users')->where('tenant_id', $tenant->id)->count())->toBeGreaterThan(0);
});

it('RN-SEED-43: un objeto que sobrevive al borrado impide retirar el centro', function () {
    seedOneDemo();
    $tenant = DB::connection('pgsql_platform')->table('tenants')->where('slug', 'demo-privado')->first();
    app(TenantContext::class)->runFor((int) $tenant->id, fn () => app(PrivateObjectStore::class)->put('exports', 'x', 'csv'));
    CommittedTenantRows::purgeAbove(0);

    expect(purgeCommand('demo-privado', ['--finish' => true])[0])->toBe(1)
        ->and(DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->exists())->toBeTrue();
});

it('CA-SEED-047: en producción se niega', function () {
    seedOneDemo();
    config(['app.env' => 'production']);

    expect(purgeCommand('demo-privado')[0])->toBe(2);

    config(['app.env' => 'testing']);
});

it('CA-SEED-048, -054: borra los objetos, anota la purga, conserva el rastro y se puede volver a generar igual', function () {
    seedOneDemo();
    $platform = DB::connection('pgsql_platform');
    $tenant = $platform->table('tenants')->where('slug', 'demo-privado')->first();
    $fingerprint = $platform->table('seed_runs')->value('fingerprint');
    $key = app(TenantContext::class)->runFor((int) $tenant->id, function (): string {
        $store = app(PrivateObjectStore::class);
        $store->put('imports/abc', 'x', 'csv');

        return $store->keysUnder('imports')[0];
    });

    [$code, $output] = purgeCommand('demo-privado');

    expect($code)->toBe(0)->and($output)->toContain("TENANT_ID={$tenant->id}")->toContain('OBJECTS=1')
        ->and(Storage::disk((string) (config('files.disk') ?: config('filesystems.default')))->exists($key))->toBeFalse();

    // Con filas pendientes, `--finish` no retira el centro.
    expect(purgeCommand('demo-privado', ['--finish' => true])[0])->toBe(1)
        ->and(Tenant::query()->where('slug', 'demo-privado')->exists())->toBeTrue();

    CommittedTenantRows::purgeAbove(0);
    $blocks = $platform->table('seed_run_blocks')->count();

    expect(purgeCommand('demo-privado', ['--finish' => true, '--report' => '{"rows":{"users":1},"objects":1}'])[0])->toBe(0)
        ->and($platform->table('tenants')->where('id', $tenant->id)->exists())->toBeFalse()
        ->and($platform->table('seed_run_tenants')->value('status'))->toBe('purgado')
        ->and($platform->table('seed_run_tenants')->value('purge_report'))->toContain('"objects"')
        ->and($platform->table('seed_runs')->value('status'))->toBe('purgada')
        ->and($platform->table('seed_run_blocks')->count())->toBe($blocks);

    seedOneDemo();

    expect($platform->table('seed_runs')->orderByDesc('id')->value('fingerprint'))->toBe($fingerprint);
});

it('RN-SEED-43: la purga recorre todas las áreas de objetos que escribe la aplicación', function () {
    $areas = [];

    foreach (File::allFiles(app_path()) as $file) {
        preg_match_all('#AREA = \'([a-z0-9_-]+)|tenants/(?:%s|\{\$[^}]+\})/([a-z0-9_-]+)#', $file->getContents(), $matches);
        $areas = [...$areas, ...array_filter([...$matches[1], ...$matches[2]])];
    }

    expect(array_values(array_diff(array_unique($areas), DemoPurgeCommand::OBJECT_AREAS)))->toBe([]);
});
