<?php

use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Seed\EnvironmentGuard;
use Tests\Support\Seed\SeedGuards;
use Tests\Support\Seed\SeedGuardViolation;
use Tests\Support\Seed\SyntheticDataGuard;

/*
 * REQ-SEED §4.1 y §12.1 (1.15b-a T1). Aquí se cubren las guardas como clases; los comandos (`demo:*`) y los lotes en
 * cola que las invocan llegan en T2 (CA-SEED-001, -005 y -006 se completan allí).
 */

beforeEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function seedSyntheticTenant(bool $synthetic, ?string $slug = null): Tenant
{
    return Tenant::factory()->create([...($slug === null ? [] : ['slug' => $slug]), 'is_synthetic' => $synthetic]);
}

function seedGuardMessage(Closure $assert): ?string
{
    try {
        $assert();
    } catch (SeedGuardViolation $violation) {
        return $violation->getMessage();
    }

    return null;
}

test('CA-SEED-001 RN-SEED-01: en production las guardas fallan', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(seedGuardMessage(fn () => (new SeedGuards)->assertCanRun()))->toContain('production');
});

test('CA-SEED-002 RN-SEED-01: un entorno desconocido, vacío o staging se rechaza como production', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    expect(fn () => (new EnvironmentGuard)->assert())->toThrow(SeedGuardViolation::class);
})->with(['staging', 'prod', 'Local', 'testing ', 'desconocido', '']);

test('CA-SEED-002 RN-SEED-01: local y testing están permitidos', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);
    config(['app.env' => $environment]);

    expect(seedGuardMessage(fn () => (new EnvironmentGuard)->assert()))->toBeNull();
})->with(['local', 'testing']);

test('CA-SEED-001 RN-SEED-01: `--env=local` no salta la guarda si APP_ENV es production', function (): void {
    // `--env=` solo cambia `app()->environment()`; `config('app.env')` sigue saliendo de `APP_ENV`.
    app()->detectEnvironment(fn (): string => 'local');
    config(['app.env' => 'production']);

    expect(seedGuardMessage(fn () => (new EnvironmentGuard)->assert()))->toContain('production');
});

test('CA-SEED-006 RN-SEED-07: en un entorno no permitido las guardas no llegan a consultar la base', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    expect(fn () => (new SeedGuards)->assertCanRun())->toThrow(SeedGuardViolation::class)
        ->and($queries)->toBe(0);
});

test('CA-SEED-004 RN-SEED-03: con centros sin marca se niega e indica cuántos y sus slugs, sin escribir nada', function (): void {
    seedSyntheticTenant(true, 'demo-sintetico');
    seedSyntheticTenant(false, 'real-b');
    // Borrado lógico: sus datos siguen en la base, así que también cuenta.
    seedSyntheticTenant(false, 'real-a')->delete();

    $before = DB::connection('pgsql_platform')->table('tenants')->orderBy('id')->get()->all();

    $message = seedGuardMessage(fn () => (new SeedGuards)->assertCanRun());

    expect($message)->toContain('2 centro(s)')->toContain('real-a, real-b')->not->toContain('demo-sintetico')
        ->and(DB::connection('pgsql_platform')->table('tenants')->orderBy('id')->get()->all())->toEqual($before);
});

test('CA-SEED-004 CA-SEED-008 RN-SEED-03: sin centros, o solo con centros sintéticos, las guardas pasan', function (): void {
    expect(seedGuardMessage(fn () => (new SeedGuards)->assertCanRun()))->toBeNull();

    seedSyntheticTenant(true);
    seedSyntheticTenant(true);

    expect(seedGuardMessage(fn () => (new SyntheticDataGuard)->assert()))->toBeNull()
        ->and(seedGuardMessage(fn () => (new SeedGuards)->assertCanRun()))->toBeNull();
});

test('CA-SEED-008 RN-SEED-09: un centro creado sin indicar la marca nace como no sintético', function (): void {
    $tenant = Tenant::query()->create(['slug' => 'sin-marca-'.Str::lower(Str::random(6)), 'name' => 'Centro ficticio', 'is_synthetic' => true]);

    // `is_synthetic` no es `$fillable`: ni siquiera pidiéndolo se asigna en masa (M2).
    expect(DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->value('is_synthetic'))->toBeFalse();
});

test('CA-SEED-008 RN-SEED-08: el guion de E2E crea sus centros, en todos los modos, desde un único punto y marcados como sintéticos', function (): void {
    $script = file_get_contents(base_path('tests/Support/e2e-real-tenant.php'));

    expect(preg_match_all('/Tenant::(query\(\)->)?(force)?[cC]reate(Quietly)?\(/', $script))->toBe(1)
        ->and($script)->toMatch("/Tenant::query\\(\\)->forceCreate\\(\\[[^\\]]*'is_synthetic' => true,?\\s*\\]\\)/s");
});

test('CA-SEED-003 RN-SEED-02: las guardas no aceptan parámetros ni leen variables de entorno o configuración', function (): void {
    foreach ([SeedGuards::class => 'assertCanRun', EnvironmentGuard::class => 'assert', SyntheticDataGuard::class => 'assert'] as $class => $method) {
        $reflection = new ReflectionClass($class);

        expect($reflection->getConstructor())->toBeNull()
            ->and($reflection->getMethod($method)->getNumberOfParameters())->toBe(0)
            // La única lectura admitida es `config('app.env')`, que solo puede restringir (`EnvironmentGuard`).
            ->and(str_replace("config('app.env')", '', file_get_contents($reflection->getFileName())))
            ->not->toMatch('/\b(env|getenv|config)\s*\(|\$_(ENV|SERVER)/');
    }
});

test('CA-SEED-007 RN-SEED-04: tests/Support queda fuera de la imagen y el código de producción no referencia el generador', function (): void {
    $effective = array_values(array_filter(
        array_map(trim(...), file(base_path('.dockerignore'))),
        fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#'),
    ));

    expect($effective)->toContain('tests/Support')
        ->and(array_filter($effective, fn (string $line): bool => str_starts_with($line, '!')))->toBe([])
        ->and((new ReflectionClass(SeedGuards::class))->getFileName())->toBe(base_path('tests/Support/Seed/SeedGuards.php'));

    $offenders = [];
    $checked = 0;

    foreach (['app', 'bootstrap', 'config', 'database', 'routes'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $checked++;

            $code = file_get_contents($file->getPathname());

            // Única referencia admitida: un registro que antes comprueba que la clase existe.
            if (str_contains($code, 'Tests\\Support\\Seed') && ! str_contains($code, 'class_exists($seedProvider)')) {
                $offenders[] = $file->getPathname();
            }
        }
    }

    expect($checked)->toBeGreaterThan(0)->and($offenders)->toBe([]);
});
