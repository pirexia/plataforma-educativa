<?php

use App\Modules\Core\Domain\ModuleCatalog;
use App\Support\Modules\ModuleAvailability;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\CommittedTenantRows;
use Tests\Support\Seed\BatchRunner;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\CentrosBlock;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\SeedServiceProvider;
use Tests\Support\SeedProbeBlock;

/*
 * REQ-SEED 1.15b-a T2: `demo:seed` y `demo:status`, lotes, huella, reanudación y bloque `centros`.
 *
 * El generador confirma transacciones en tres conexiones, así que estos tests salen de la transacción envolvente y
 * limpian lo confirmado al terminar (primero `pgsql`, después `pgsql_platform`).
 */

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app()->detectEnvironment(fn (): string => 'testing');
    app(TenantContext::class)->leave();
    seedReset(0);
});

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

function seedProbe(?string $module = null, string $code = 'sonda'): SeedProbeBlock
{
    $probe = new SeedProbeBlock($module, $code);
    app()->instance(BlockRegistry::class, new BlockRegistry(app(ModuleCatalog::class), [app(CentrosBlock::class), $probe]));

    return $probe;
}

function seedLastRun(): object
{
    return DB::connection('pgsql_platform')->table('seed_runs')->orderByDesc('id')->first();
}

function seedBlocks(string $code): array
{
    return DB::connection('pgsql_platform')->table('seed_run_blocks')->where('block_code', $code)->orderBy('id')->get()->all();
}

function seedProbePeople(): int
{
    return DB::connection('pgsql_platform')->table('people')->where('contact_email', 'like', 'sonda-%')->count();
}

function seedNothingWritten(): void
{
    $platform = DB::connection('pgsql_platform');

    expect($platform->table('seed_runs')->count())->toBe(0)
        ->and($platform->table('tenants')->where('is_synthetic', true)->count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
}

test('CA-SEED-001 CA-SEED-002 CA-SEED-006: fuera de local y testing demo:seed sale con 2 sin escribir ni consultar', function (string $environment): void {
    app()->make(Kernel::class)->all();
    app()->detectEnvironment(fn (): string => $environment);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    [$code] = seedCommand(['--seed' => '1', '--sync' => true]);

    expect($code)->toBe(2)->and($queries)->toBe([]);
    seedNothingWritten();
})->with(['production', 'staging', 'desconocido', '']);

test('CA-SEED-003: ninguna opción de demo:seed ni de demo:status relaja las guardas', function (): void {
    $commands = app()->make(Kernel::class)->all();
    $own = fn (string $name): array => array_keys($commands[$name]->getDefinition()->getOptions());

    expect($own('demo:seed'))->toBe(['profiles', 'seed', 'volume', 'academic-year', 'blocks', 'run', 'resume', 'abandon', 'sync'])
        ->and($own('demo:status'))->toBe(['json']);
});

test('CA-SEED-004: con un centro sin marca demo:seed sale con 2 y no escribe', function (): void {
    Tenant::factory()->create(['slug' => 'real-uno']);

    [$code, $output] = seedCommand(['--sync' => true]);

    expect($code)->toBe(2)->and($output)->toContain('real-uno');
    seedNothingWritten();
});

test('CA-SEED-007: el generador no se registra en production y solo se carga si la clase existe', function (): void {
    expect(SeedServiceProvider::shouldRegister(app()))->toBeTrue()
        ->and(file_get_contents(base_path('bootstrap/providers.php')))->toContain('class_exists($seedProvider) ? [$seedProvider] : []');

    app()->detectEnvironment(fn (): string => 'production');

    expect(SeedServiceProvider::shouldRegister(app()))->toBeFalse();
});

test('rechazos previos: perfil, volumen, semilla, curso, bloque, opciones y slug ocupado no escriben', function (array $options): void {
    [$code] = seedCommand($options);

    expect($code)->toBe(2);
    seedNothingWritten();
})->with([
    'perfil' => [['--profiles' => 'demo-otro']],
    'volumen' => [['--volume' => 'enorme']],
    'semilla' => [['--seed' => '1.5']],
    'curso' => [['--academic-year' => '25/26']],
    'bloque' => [['--blocks' => 'nada']],
    'opciones' => [['--run' => 'x', '--seed' => '1']],
    'ejecución' => [['--run' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']],
]);

test('bloque sin su previo, o slug ocupado por un centro sintético: salida 2', function (): void {
    seedProbe();
    expect(seedCommand(['--blocks' => 'sonda'])[0])->toBe(2);
    seedNothingWritten();

    Tenant::factory()->create(['slug' => 'demo-publico', 'is_synthetic' => true]);
    [$code, $output] = seedCommand(['--sync' => true]);

    expect($code)->toBe(2)->and($output)->toContain('demo-publico')
        ->and(DB::connection('pgsql_platform')->table('seed_runs')->count())->toBe(0);
});

test('CA-SEED-011 CA-SEED-014 CA-SEED-035: centros crea los tres centros sintéticos, sin correos, y deja constancia', function (): void {
    Mail::fake();
    config(['queue.default' => 'database']);

    [$code, $output] = seedCommand(['--seed' => '4242']);

    expect($code)->toBe(0)->and($output)->toContain('4242')->and(config('queue.default'))->toBe('database');
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect(DB::table('jobs')->count())->toBe(0);

    $platform = DB::connection('pgsql_platform');
    $tenants = $platform->table('tenants')->orderBy('slug')->get();
    expect($tenants->pluck('name', 'slug')->all())->toBe([
        'demo-concertado' => 'Colegio Demo Uno', 'demo-privado' => 'Colegio Demo Tres', 'demo-publico' => 'CEIP Demo Dos',
    ])->and($tenants->pluck('is_synthetic')->unique()->all())->toBe([true])
        ->and($tenants->pluck('status')->unique()->all())->toBe(['activo']);

    foreach ($tenants as $tenant) {
        $profile = DemoProfile::from($tenant->slug);
        $modules = $platform->table('module_subscriptions')->where('tenant_id', $tenant->id)->where('enabled', true)->orderBy('module_code')->pluck('module_code')->all();
        $settings = $platform->table('tenant_settings')->where('tenant_id', $tenant->id)->first();
        $admin = $platform->table('users')->where('tenant_id', $tenant->id)->get();

        expect($modules)->toBe($profile->modules())
            ->and($settings->color_primary)->toBe($profile->primaryColor())
            ->and(json_decode($settings->active_locales))->toBe(['es-ES', 'en', 'de', 'fr'])
            ->and($admin->pluck('email')->all())->toBe([$profile->adminEmail()])
            ->and($platform->table('user_invitations')->where('tenant_id', $tenant->id)->whereNull('revoked_at')->count())->toBe(0)
            ->and($platform->table('audit_logs')->where('tenant_id', $tenant->id)->where('event', 'created')->distinct()->pluck('actor_type')->all())->toBe(['console']);
    }

    $students = $platform->table('seed_run_tenants')->pluck('student_count')->all();
    expect(array_unique($students))->toHaveCount(3);
    foreach ($students as $count) {
        expect($count)->toBeGreaterThanOrEqual(300)->toBeLessThanOrEqual(450);
    }

    $run = seedLastRun();
    expect($run->status)->toBe('completada')->and((int) $run->seed)->toBe(4242)->and($run->volume)->toBe('reduced')
        ->and($run->reference_academic_year)->toBe((string) (now()->year - 1))->and($run->generator_version)->toBe('1')
        ->and($run->environment)->toBe('testing')->and($run->started_at)->not->toBeNull()->and($run->finished_at)->not->toBeNull()
        ->and($run->fingerprint)->toHaveLength(64)->and($run->verifier_passed)->toBeNull();

    foreach (seedBlocks('centros') as $block) {
        expect($block->status)->toBe('completado')->and($block->block_fingerprint)->toHaveLength(64)
            ->and(json_decode($block->row_counts, true)['roles'])->toBe(16);
    }
});

test('OPEN-SEED-08 RN-SEED-27: el concertado contrata todos los módulos no esenciales y los tres repartos difieren', function (): void {
    $all = collect(app(ModuleCatalog::class)->all())->reject(fn ($m): bool => $m->essential)->map(fn ($m): string => $m->code)->sort()->values()->all();

    expect(DemoProfile::Concertado->modules())->toBe($all)
        ->and(DemoProfile::Publico->modules())->toBe(array_values(array_diff($all, ['prl', 'inf'])))
        ->and(DemoProfile::Privado->modules())->toBe(array_values(array_diff($all, ['inf'])));
});

test('CA-SEED-013: un bloque de un módulo no contratado queda omitido y el módulo está desactivado en ese centro', function (): void {
    $probe = seedProbe('prl');

    expect(seedCommand(['--seed' => '7', '--sync' => true])[0])->toBe(0);

    $status = DB::connection('pgsql_platform')->table('seed_run_blocks as b')->join('tenants as t', 't.id', '=', 'b.tenant_id')
        ->where('b.block_code', 'sonda')->orderBy('t.slug')->pluck('b.status', 't.slug')->all();
    expect($status)->toBe(['demo-concertado' => 'completado', 'demo-privado' => 'completado', 'demo-publico' => 'omitido'])
        ->and(seedProbePeople())->toBe(12);

    $publico = Tenant::findBySlug('demo-publico');
    app(TenantContext::class)->runFor($publico->id, fn () => expect(app(ModuleAvailability::class)->isEnabled('prl'))->toBeFalse());
});

test('CA-SEED-026 CA-SEED-027: misma semilla, misma huella; otra semilla, otra huella', function (): void {
    $fingerprint = function (string $seed): string {
        seedReset(0);
        expect(seedCommand(['--seed' => $seed, '--academic-year' => '2025', '--sync' => true])[0])->toBe(0);

        return seedLastRun()->fingerprint;
    };

    $first = $fingerprint('99');

    expect($fingerprint('99'))->toBe($first)->and($fingerprint('100'))->not->toBe($first);
});

test('CA-SEED-028 CA-SEED-037: en cola (worker long) y en línea producen la misma huella', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '5', '--sync' => true])[0])->toBe(0);
    $sync = seedLastRun()->fingerprint;
    seedReset(0);

    [$code, $output] = seedCommand(['--seed' => '5']);
    expect($code)->toBe(0)->and($output)->toContain('worker-long')
        ->and(seedLastRun()->status)->toBe('pendiente')
        ->and(DB::table('jobs')->pluck('queue')->unique()->all())->toBe(['long'])
        ->and(DB::table('jobs')->count())->toBe(3);

    expect(Artisan::call('demo:status', ['--json' => true]))->toBe(0);
    $json = json_decode(Artisan::output(), true);
    expect($json['run']['status'])->toBe('pendiente')->and($json['tenants'])->toHaveCount(3)
        ->and($json['tenants'][0]['blocks'][1])->toMatchArray(['code' => 'sonda', 'status' => 'pendiente', 'batches_done' => 0, 'batches_total' => 3]);

    Artisan::call('queue:work', ['connection' => 'database_long', '--queue' => 'long', '--stop-when-empty' => true]);

    expect(seedLastRun()->status)->toBe('completada')->and(seedLastRun()->fingerprint)->toBe($sync)
        ->and(DB::connection('pgsql_owner')->table('failed_jobs')->count())->toBe(0);
    expect(Artisan::call('demo:status'))->toBe(0);
    expect(Artisan::output())->toContain('demo-concertado')->toContain('3/3');
});

test('CA-SEED-005: un lote encolado no escribe con el entorno no permitido o un centro real, y queda fallido', function (string $case): void {
    seedProbe();
    expect(seedCommand(['--seed' => '5', '--profiles' => 'demo-publico'])[0])->toBe(0);

    if ($case === 'entorno') {
        app()->detectEnvironment(fn (): string => 'production');
    } else {
        Tenant::factory()->create(['slug' => 'real-dos']);
    }

    Artisan::call('queue:work', ['connection' => 'database_long', '--queue' => 'long', '--stop-when-empty' => true]);

    expect(seedProbePeople())->toBe(0)
        ->and(seedBlocks('sonda')[0]->status)->toBe('fallido')
        ->and(seedLastRun()->status)->toBe('fallida')
        ->and(DB::table('jobs')->count())->toBe(0);
})->with(['entorno', 'centro real']);

test('CA-SEED-036 RN-SEED-36 RN-SEED-38: un lote que falla no deja nada a medias y la reanudación da la misma huella', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '11', '--profiles' => 'demo-privado', '--sync' => true])[0])->toBe(0);
    $clean = seedLastRun()->fingerprint;
    seedReset(0);

    $probe = seedProbe();
    $probe->failOnBatch = 1;
    [$code] = seedCommand(['--seed' => '11', '--profiles' => 'demo-privado', '--sync' => true]);
    $run = seedLastRun();

    expect($code)->toBe(1)->and($run->status)->toBe('fallida')->and(seedProbePeople())->toBe(2)
        ->and(seedBlocks('sonda')[0])->status->toBe('fallido')->batches_done->toBe(1)->last_error->toBe('RuntimeException');

    expect(seedCommand(['--resume' => $run->public_id, '--sync' => true])[0])->toBe(0);

    expect(seedProbePeople())->toBe(6)
        ->and(seedLastRun()->status)->toBe('completada')
        ->and(seedLastRun()->fingerprint)->toBe($clean)
        ->and(seedBlocks('sonda')[0]->batches_done)->toBe(3);
});

test('RN-SEED-36: entregar dos veces un lote hecho no repite nada', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '3', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $job = unserialize(json_decode(DB::table('jobs')->value('payload'), true)['data']['command']);

    app(BatchRunner::class)->run($job->context, $job->batch);
    app(BatchRunner::class)->run($job->context, $job->batch);

    expect(seedProbePeople())->toBe(2)->and(seedBlocks('sonda')[0]->batches_done)->toBe(1);
});

test('CA-SEED-038: con una ejecución activa se rechaza otra; --abandon libera el cerrojo', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '8', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $active = seedLastRun()->public_id;

    [$code, $output] = seedCommand(['--profiles' => 'demo-publico', '--sync' => true]);
    expect($code)->toBe(2)->and($output)->toContain($active)
        ->and(DB::connection('pgsql_platform')->table('tenants')->count())->toBe(1);

    expect(seedCommand(['--abandon' => $active])[0])->toBe(0)->and(seedLastRun()->status)->toBe('fallida');

    // Los lotes que quedaron en la cola de la ejecución abandonada ya no escriben.
    Artisan::call('queue:work', ['connection' => 'database_long', '--queue' => 'long', '--stop-when-empty' => true]);
    expect(seedProbePeople())->toBe(0)
        ->and(seedCommand(['--profiles' => 'demo-publico', '--sync' => true])[0])->toBe(0);
});

test('CA-SEED-029: ampliar con un bloque nuevo no cambia la huella de los anteriores', function (): void {
    expect(seedCommand(['--seed' => '21', '--sync' => true])[0])->toBe(0);
    $run = seedLastRun();
    $before = array_column(seedBlocks('centros'), 'block_fingerprint');

    seedProbe();
    expect(seedCommand(['--run' => $run->public_id, '--blocks' => 'sonda', '--sync' => true])[0])->toBe(0);

    expect(array_column(seedBlocks('centros'), 'block_fingerprint'))->toBe($before)
        ->and(seedLastRun()->status)->toBe('completada')
        ->and(seedLastRun()->fingerprint)->not->toBe($run->fingerprint)
        ->and(seedProbePeople())->toBe(18)
        ->and(seedCommand(['--run' => $run->public_id, '--blocks' => 'sonda'])[0])->toBe(2);
});

test('CA-SEED-032 CA-SEED-033 INV-001: el bloque escribe por la conexión de tenant y RLS rechaza otro centro', function (): void {
    expect(seedCommand(['--profiles' => 'demo-publico', '--sync' => true])[0])->toBe(0);
    $other = Tenant::findBySlug('demo-publico')->id;

    $probe = seedProbe();
    $probe->foreignTenantId = $other;
    [$code] = seedCommand(['--profiles' => 'demo-privado', '--sync' => true]);

    expect($code)->toBe(1)
        ->and($probe->writes[0])->toBe(['connection' => 'pgsql', 'user' => 'plataforma_app'])
        ->and(seedBlocks('sonda')[0]->last_error)->toBe('QueryException SQLSTATE 42501')
        ->and(seedProbePeople())->toBe(0);
});
