<?php

use App\Models\ModuleSubscription;
use App\Modules\Core\Domain\ModuleCatalog;
use App\Support\Modules\ModuleAvailability;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\CommittedTenantRows;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;
use Tests\Support\Seed\BatchRunner;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\CentrosBlock;
use Tests\Support\Seed\Blocks\PersonalBlock;
use Tests\Support\Seed\ConventionVerifier;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\SeedBatchJob;
use Tests\Support\Seed\SeedPassword;
use Tests\Support\Seed\SeedRejected;
use Tests\Support\Seed\SeedRunFailed;
use Tests\Support\Seed\SeedRunStore;
use Tests\Support\Seed\SeedServiceProvider;
use Tests\Support\Seed\SyntheticDocuments;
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

/** Sin `--memory` alto, el trabajador sale tras un lote si el proceso de test (suite en paralelo) ya supera 128 MB. */
function seedWork(): void
{
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'default', '--stop-when-empty' => true, '--memory' => 4096]);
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

    [$code, $output] = seedCommand(['--seed' => '4242', '--sync' => true]);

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
            ->and($admin->pluck('email')->all())->toContain($profile->adminEmail())
            ->and($admin->pluck('status')->unique()->all())->toBe(['activo'])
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
        ->and($run->fingerprint)->toHaveLength(64)->and($run->verifier_passed)->toBeTrue();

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

test('CA-SEED-028 CA-SEED-037: en cola (worker, cola default) y en línea producen la misma huella', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '5', '--sync' => true])[0])->toBe(0);
    $sync = seedLastRun()->fingerprint;
    seedReset(0);

    [$code, $output] = seedCommand(['--seed' => '5']);
    expect($code)->toBe(0)->and($output)->toContain('worker')
        ->and(seedLastRun()->status)->toBe('pendiente')
        ->and(DB::table('jobs')->pluck('queue')->unique()->all())->toBe(['default'])
        ->and(DB::table('jobs')->count())->toBe(3);

    expect(Artisan::call('demo:status', ['--json' => true]))->toBe(0);
    $json = json_decode(Artisan::output(), true);
    expect($json['run']['status'])->toBe('pendiente')->and($json['tenants'])->toHaveCount(3)
        ->and($json['tenants'][0]['blocks'][1])->toMatchArray(['code' => 'sonda', 'status' => 'pendiente', 'batches_done' => 0, 'batches_total' => 3]);

    seedWork();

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

    seedWork();

    expect(seedProbePeople())->toBe(0)
        ->and(seedBlocks('sonda')[0]->status)->toBe('fallido')
        ->and(seedBlocks('sonda')[0]->last_error)->toBe($case === 'entorno' ? 'seed.guard.environment' : 'seed.guard.non_synthetic')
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
    $job = unserialize(app('encrypter')->decrypt(json_decode(DB::table('jobs')->value('payload'), true)['data']['command']));

    // `RN-SEED-35`: por debajo del `retry_after` de la conexión que consume `worker`.
    expect($job->connection)->toBe('database')->and($job->queue)->toBe('default')
        ->and($job->timeout)->toBeLessThan((int) config('queue.connections.database.retry_after'));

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
    seedWork();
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

test('CA-SEED-010 CA-SEED-018 CA-SEED-021 CA-SEED-022 CA-SEED-044: curso y personal dejan el curso activo, cuentas activas y la convención sintética', function (): void {
    expect(seedCommand(['--seed' => '77', '--academic-year' => '2025', '--sync' => true])[0])->toBe(0);
    $platform = DB::connection('pgsql_platform');

    foreach ($platform->table('tenants')->get() as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where('tenant_id', $tenant->id);
        $students = (int) $platform->table('seed_run_tenants')->where('affected_tenant_id', $tenant->id)->value('student_count');
        $expected = PersonalBlock::staff($students);
        $roles = $platform->table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('role_user.tenant_id', $tenant->id)
            ->selectRaw('roles.code, count(*) as total')->groupBy('roles.code')->pluck('total', 'code')->all();
        $documents = $of('people')->pluck('document_type')->countBy()->all();

        expect($of('academic_years')->get(['code', 'status'])->map(fn (object $y): array => (array) $y)->all())->toBe([['code' => '2025-2026', 'status' => 'activo']])
            ->and($roles)->toEqual([...$expected, 'administrador_centro' => 1])
            ->and($of('users')->where('status', '!=', 'activo')->count())->toBe(0)
            ->and($of('people')->pluck('locale')->unique()->sort()->values()->all())->toBe(['de', 'en', 'es-ES', 'fr'])
            ->and($of('people')->whereNotNull('contact_phone')->count())->toBe(0)
            ->and($documents['dni'])->toBe(1)->and($documents['nie'])->toBe(1)
            ->and($of('user_mfa_exemptions')->count())->toBe(1);

        foreach ($of('people')->whereIn('document_type', ['dni', 'nie'])->pluck('document_number') as $number) {
            expect(SyntheticDocuments::hasValidCheckLetter($number))->toBeFalse();
        }

        foreach ($of('people')->where('document_type', 'pasaporte')->pluck('document_number') as $number) {
            expect($number)->toStartWith('DEMO');
        }

        foreach ($of('users')->pluck('email') as $email) {
            expect($email)->toMatch('/@example\.(com|org)$/');
        }
    }
});

test('CA-SEED-023 RN-SEED-19: si el verificador no pasa, la ejecución queda fallida y el comando sale con 1', function (): void {
    $probe = seedProbe();
    $probe->violations = ['sonda.rota'];

    [$code, $output] = seedCommand(['--seed' => '6', '--profiles' => 'demo-publico', '--sync' => true]);

    expect($code)->toBe(1)->and($output)->toContain('sonda.rota')
        ->and(seedLastRun()->status)->toBe('fallida')->and(seedLastRun()->verifier_passed)->toBeFalse()
        ->and(seedLastRun()->error_summary)->toBe('demo-publico: sonda.rota');
});

test('CA-SEED-020 CA-SEED-021 CA-SEED-022: el verificador detecta nombre, correo, teléfono y documento fuera de la convención', function (): void {
    expect(seedCommand(['--seed' => '9', '--profiles' => 'demo-publico', '--sync' => true])[0])->toBe(0);
    $tenant = Tenant::findBySlug('demo-publico');

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        $verifier = app(ConventionVerifier::class);
        expect($verifier->violations($tenant->id, DemoProfile::Publico))->toBe([]);

        DB::table('people')->where('tenant_id', $tenant->id)->where('document_type', 'dni')->update([
            'given_name' => 'Zzz', 'contact_email' => 'persona@ejemplo.test', 'contact_phone' => '600000000', 'document_number' => '00000000T',
        ]);

        expect($verifier->violations($tenant->id, DemoProfile::Publico))->toBe([
            'people.name_outside_catalog(1)', 'people.email_domain(1)', 'people.phone(1)', 'people.document_valid_check_digit(1)',
        ]);
    });
});

test('CA-SEED-042 RN-SEED-31: una DEMO_SEED_PASSWORD que no cumple la política se rechaza sin escribir', function (): void {
    $_SERVER['DEMO_SEED_PASSWORD'] = 'corta';

    try {
        expect(seedCommand(['--sync' => true])[0])->toBe(2);
        seedNothingWritten();
    } finally {
        unset($_SERVER['DEMO_SEED_PASSWORD']);
    }
});

test('CA-SEED-041 RN-SEED-30: fuera de local y testing la variable es obligatoria', function (): void {
    app()->detectEnvironment(fn (): string => 'staging');

    expect(fn () => SeedPassword::resolve())->toThrow(SeedRejected::class, 'DEMO_SEED_PASSWORD');
});

test('CA-SEED-040 CA-SEED-043 RN-SEED-32: la contraseña de la variable no sale por la salida ni se guarda; la generada se muestra una vez', function (): void {
    $_SERVER['DEMO_SEED_PASSWORD'] = 'Variable-Ficticia-2468';

    try {
        [$code, $output] = seedCommand(['--seed' => '12', '--profiles' => 'demo-publico', '--sync' => true]);
    } finally {
        unset($_SERVER['DEMO_SEED_PASSWORD']);
    }

    $platform = DB::connection('pgsql_platform');
    $hashes = $platform->table('users')->pluck('password');
    expect($code)->toBe(0)->and($output)->not->toContain('Variable-Ficticia-2468')
        ->and(json_encode($platform->table('seed_runs')->get()))->not->toContain('Variable-Ficticia-2468')
        ->and(json_encode($platform->table('seed_run_blocks')->get()))->not->toContain('Variable-Ficticia-2468')
        ->and($hashes->every(fn (string $hash): bool => Hash::check('Variable-Ficticia-2468', $hash)))->toBeTrue();

    seedReset(0);
    [$code, $output] = seedCommand(['--seed' => '12', '--profiles' => 'demo-publico', '--sync' => true]);
    expect($code)->toBe(0)->and(preg_match_all('/Dm-7[A-Za-z0-9]{20,}/', $output, $found))->toBe(1)
        ->and(Hash::check($found[0][0], $platform->table('users')->value('password')))->toBeTrue();
});

/** El primer lote encolado, tal como lo recibiría el trabajador. */
function seedQueuedJob(): SeedBatchJob
{
    return unserialize(app('encrypter')->decrypt(json_decode(DB::table('jobs')->orderBy('id')->value('payload'), true)['data']['command']));
}

test('RN-SEED-38: reanudar o ampliar se rechaza si el estado cambió entre la lectura y la escritura', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '14', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $run = seedLastRun();
    $changed = false;
    DB::listen(function ($query) use (&$changed, $run): void {
        if (! $changed && str_starts_with($query->sql, 'select * from "seed_runs" where "public_id"')) {
            $changed = true;
            DB::connection('pgsql_owner')->table('seed_runs')->where('id', $run->id)->update(['status' => 'fallida']);
        }
    });

    [$code, $output] = seedCommand(['--resume' => $run->public_id, '--sync' => true]);

    expect($changed)->toBeTrue()->and($code)->toBe(2)->and($output)->toContain($run->public_id)
        ->and(seedLastRun()->status)->toBe('fallida')->and((int) seedLastRun()->generation)->toBe(0)
        ->and(seedProbePeople())->toBe(0);
});

test('RN-SEED-38: no se reanuda una ejecución que otro proceso está escribiendo', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '15', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $run = seedLastRun();
    $other = DB::connection('pgsql_owner');
    $key = ["seed-run:{$run->id}"];
    $other->select('select pg_advisory_lock(hashtextextended(?, 0))', $key);

    try {
        [$code] = seedCommand(['--resume' => $run->public_id, '--sync' => true]);
    } finally {
        $other->select('select pg_advisory_unlock(hashtextextended(?, 0))', $key);
    }

    expect($code)->toBe(2)->and(seedProbePeople())->toBe(0)->and(seedLastRun()->status)->toBe('pendiente')
        ->and(seedCommand(['--resume' => $run->public_id, '--sync' => true])[0])->toBe(0);
});

test('RN-SEED-30 RN-SEED-38: los trabajos encolados antes de --resume no escriben con el hash anterior', function (): void {
    $probe = seedProbe();

    try {
        $_SERVER['DEMO_SEED_PASSWORD'] = 'Primera-Ficticia-2468';
        expect(seedCommand(['--seed' => '16', '--profiles' => 'demo-privado'])[0])->toBe(0);
        $run = seedLastRun();
        $_SERVER['DEMO_SEED_PASSWORD'] = 'Segunda-Ficticia-1357';
        expect(seedCommand(['--resume' => $run->public_id])[0])->toBe(0)->and(DB::table('jobs')->count())->toBe(2);
    } finally {
        unset($_SERVER['DEMO_SEED_PASSWORD']);
    }

    seedWork();

    expect($probe->hashes)->toHaveCount(3)
        ->and(collect($probe->hashes)->every(fn (string $hash): bool => Hash::check('Segunda-Ficticia-1357', $hash)))->toBeTrue()
        ->and(seedLastRun()->status)->toBe('completada');
});

test('RN-SEED-16: el fallo de un lote en cola no arrastra el mensaje original (puede llevar el hash)', function (): void {
    $probe = seedProbe();
    expect(seedCommand(['--seed' => '17', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $probe->failOnBatch = 0;
    $probe->failMessage = 'hash-secreto-en-el-mensaje';
    $caught = null;

    try {
        seedQueuedJob()->handle(app(BatchRunner::class), app(SeedRunStore::class));
    } catch (SeedRunFailed $exception) {
        $caught = $exception;
    }

    expect($caught?->getMessage())->toBe('RuntimeException')->and($caught?->getPrevious())->toBeNull()
        ->and((string) $caught)->not->toContain('hash-secreto');
});

test('CA-SEED-038 RN-SEED-38: --abandon no exige la versión actual del generador', function (): void {
    seedProbe();
    expect(seedCommand(['--seed' => '18', '--profiles' => 'demo-privado'])[0])->toBe(0);
    $run = seedLastRun();
    DB::connection('pgsql_platform')->table('seed_runs')->where('id', $run->id)->update(['generator_version' => '0']);

    expect(seedCommand(['--resume' => $run->public_id])[0])->toBe(2)
        ->and(seedCommand(['--abandon' => $run->public_id])[0])->toBe(0)
        ->and(seedLastRun()->status)->toBe('fallida');
});

test('RN-SEED-36 INV-003: las suscripciones están confirmadas y auditadas antes de anotar el bloque centros', function (): void {
    $seen = [];
    DB::listen(function ($query) use (&$seen): void {
        if (str_starts_with($query->sql, 'update "seed_run_blocks"') && ($query->bindings[0] ?? null) === 'completado') {
            // Otra conexión: solo ve lo confirmado por la de plataforma.
            $seen[] = DB::connection('pgsql')->table('module_subscriptions')->count('id');

            if (count($seen) === 1) {
                throw new RuntimeException('fallo al anotar el lote');
            }
        }
    });

    expect(seedCommand(['--seed' => '19', '--profiles' => 'demo-privado', '--sync' => true])[0])->toBe(1);
    $modules = count(DemoProfile::Privado->modules());
    expect($seen)->toBe([$modules])->and(seedBlocks('centros')[0]->status)->toBe('fallido');

    expect(seedCommand(['--resume' => seedLastRun()->public_id, '--sync' => true])[0])->toBe(0);

    $platform = DB::connection('pgsql_platform');
    // El intento fallido y, al reanudar, los cuatro bloques del centro.
    expect($seen)->toBe(array_fill(0, 5, $modules))
        ->and($platform->table('module_subscriptions')->count())->toBe($modules)
        ->and($platform->table('audit_logs')->where('auditable_type', (new ModuleSubscription)->getMorphClass())->where('event', 'created')->count())->toBe($modules);
});

test('CA-SEED-010 RN-SEED-26: el reparto en grupos suma el alumnado, no pasa del máximo y cada perfil tiene sus etapas', function (): void {
    expect(array_keys(AcademicCatalog::levels(DemoProfile::Concertado)))->toBe(['INF03', 'PRI', 'ESO'])
        ->and(AcademicCatalog::levels(DemoProfile::Publico))->toBe(['INF36' => 'publico', 'PRI' => 'publico'])
        ->and(array_keys(AcademicCatalog::levels(DemoProfile::Privado)))->toBe(['INF36', 'PRI', 'ESO', 'BAC']);

    foreach (DemoProfile::cases() as $profile) {
        $max = [];

        foreach (array_keys(AcademicCatalog::levels($profile)) as $level) {
            foreach (AcademicCatalog::courses($level) as $course) {
                $max[$course['code']] = $course['max'];
            }
        }

        // Todo el rango de `RN-SEED-28`: el plan de docencia cabe siempre en el horario sin choques.
        for ($students = 300; $students <= 1200; $students++) {
            $groups = AcademicPlan::groups($profile, $students);
            $perCourse = [];

            foreach ($groups as $group) {
                expect($group['size'])->toBeGreaterThan(0)->toBeLessThanOrEqual($max[$group['course']]);
                $perCourse[$group['course']] = ($perCourse[$group['course']] ?? 0) + $group['size'];
            }

            expect(array_sum($perCourse))->toBe($students)->and(count($perCourse))->toBe(count($max))
                ->and(max($perCourse) - min($perCourse))->toBeLessThanOrEqual(1);

            if ($students % 25 !== 0) {
                continue;
            }

            $teachers = PersonalBlock::staff($students)['docente'];
            $byTeacher = [];
            $byGroup = [];
            $plan = AcademicPlan::teaching($profile, $students, $teachers, $students);

            foreach ($plan as $index => $entry) {
                expect(array_column($entry['subjects'], 'teacher'))->toContain($entry['tutor']);

                foreach ($entry['subjects'] as $teaching) {
                    foreach ($teaching['slots'] as $slot) {
                        $byTeacher[] = "{$teaching['teacher']}-{$slot}";
                        $byGroup[] = "{$index}-{$slot}";
                    }
                }
            }

            expect($byTeacher)->toBe(array_values(array_unique($byTeacher)))
                ->and($byGroup)->toBe(array_values(array_unique($byGroup)))
                ->and(count(array_unique(array_map(fn (string $key): string => explode('-', $key)[0], $byTeacher))))->toBe($teachers);
        }
    }
});

test('CA-SEED-010 CA-SEED-032 CA-SEED-034 RN-SEED-27 INV-001 INV-003: estructura deja grupos, docencia, horario, períodos y escalas, auditados', function (): void {
    [$code, $output] = seedCommand(['--seed' => '31', '--academic-year' => '2025', '--sync' => true]);
    expect($output)->not->toContain('estructura.')->and($code)->toBe(0);
    $platform = DB::connection('pgsql_platform');

    foreach ($platform->table('tenants')->get() as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where('tenant_id', $tenant->id);
        $profile = DemoProfile::from($tenant->slug);
        $students = (int) $platform->table('seed_run_tenants')->where('affected_tenant_id', $tenant->id)->value('student_count');
        $groups = count(AcademicPlan::groups($profile, $students));

        expect($of('education_levels')->pluck('regime', 'code')->all())->toEqual(AcademicCatalog::levels($profile))
            ->and($of('groups')->count())->toBe($groups)
            ->and($of('group_tutors')->count())->toBe($groups)
            // Cada docente queda con asignaciones.
            ->and($of('teaching_assignments')->distinct()->count('user_id'))->toBe(PersonalBlock::staff($students)['docente'])
            ->and($of('teaching_assignments')->count())->toBe($of('group_subjects')->count())
            ->and($of('timetable_sessions')->count())->toBeGreaterThanOrEqual($groups * 10)
            ->and($of('academic_periods')->pluck('period_type')->unique()->values()->all())->toBe(['trimestre'])
            ->and($of('grading_scales')->orderBy('code')->pluck('code')->all())->toBe(['CUAL', 'NUM10']);

        // `CA-SEED-034`: cada alta deja su `created` con actor de consola.
        foreach (['group' => 'groups', 'teaching_assignment' => 'teaching_assignments', 'timetable_session' => 'timetable_sessions', 'grading_scale' => 'grading_scales'] as $type => $table) {
            expect($of('audit_logs')->where('auditable_type', $type)->where('event', 'created')->where('actor_type', 'console')->count())
                ->toBe($of($table)->count());
        }
    }

    // `INV-001`: ninguna asignación docente apunta a un usuario o a un grupo de otro centro.
    $crossed = $platform->table('teaching_assignments as ta')
        ->join('users as u', 'u.id', '=', 'ta.user_id')
        ->join('groups as g', 'g.id', '=', 'ta.group_id')
        ->whereRaw('(u.tenant_id <> ta.tenant_id or g.tenant_id <> ta.tenant_id)')->count();

    expect($crossed)->toBe(0)->and($platform->table('teaching_assignments')->distinct()->count('tenant_id'))->toBe(3);
});
