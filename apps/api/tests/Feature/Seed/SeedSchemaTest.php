<?php

use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * REQ-SEED, datos.md §1 (1.15b-a T1): `tenants.is_synthetic`, `seed_runs`, `seed_run_tenants` y `seed_run_blocks`.
 * Las filas se crean por la conexión de plataforma (como hará el generador), que confirma de verdad: se limpian aquí.
 */

function seedCleanup(): void
{
    $platform = DB::connection('pgsql_platform');
    $platform->table('seed_run_blocks')->delete();
    $platform->table('seed_run_tenants')->delete();
    $platform->table('seed_runs')->delete();
    $platform->table('tenants')->delete();
}

beforeEach(fn () => seedCleanup());
afterEach(function (): void {
    // La transacción del test (plataforma_app) retiene bloqueos sobre las filas que actualizó: hay que soltarlos antes
    // de borrar por la conexión de plataforma, que es otra sesión, o el borrado espera para siempre.
    DB::connection('pgsql')->rollBack(0);
    seedCleanup();
});

function seedRunRow(string $status = 'pendiente'): array
{
    return [
        'public_id' => (string) Str::ulid(), 'seed' => 42, 'volume' => 'reduced', 'reference_academic_year' => '2025',
        'generator_version' => '1', 'environment' => 'testing', 'status' => $status,
    ];
}

/** @return array{tenant: int, runTenant: int, block: int} */
function seedBlockFor(int $runId, string $profile): array
{
    $platform = DB::connection('pgsql_platform');
    $tenant = Tenant::factory()->create(['is_synthetic' => true]);

    $runTenant = $platform->table('seed_run_tenants')->insertGetId([
        'seed_run_id' => $runId, 'affected_tenant_id' => $tenant->id, 'tenant_slug' => $tenant->slug,
        'profile_key' => $profile, 'student_count' => 10,
    ]);
    $block = $platform->table('seed_run_blocks')->insertGetId([
        'tenant_id' => $tenant->id, 'seed_run_tenant_id' => $runTenant, 'block_code' => 'centros',
    ]);

    return ['tenant' => $tenant->id, 'runTenant' => $runTenant, 'block' => $block];
}

/** Ejecuta en un punto de salvaguarda para que el fallo esperado no aborte la transacción del test. */
function seedExpectSqlState(Closure $statement, string $sqlState, string $connection = 'pgsql'): void
{
    try {
        DB::connection($connection)->transaction($statement);
    } catch (QueryException $e) {
        expect($e->errorInfo[0] ?? null)->toBe($sqlState, $e->getMessage());

        return;
    }

    test()->fail("La sentencia no falló (se esperaba SQLSTATE {$sqlState}).");
}

test('CA-SEED-009 RN-SEED-09: la marca de sintético no se puede cambiar por la conexión de plataforma', function (bool $original): void {
    $tenant = Tenant::factory()->create(['is_synthetic' => $original]);
    $platform = DB::connection('pgsql_platform');

    seedExpectSqlState(
        fn () => $platform->table('tenants')->where('id', $tenant->id)->update(['is_synthetic' => ! $original]),
        '23514',
        'pgsql_platform',
    );

    // Escribir el mismo valor y cambiar otras columnas sigue permitido.
    expect($platform->table('tenants')->where('id', $tenant->id)->update(['is_synthetic' => $original, 'name' => 'Otro nombre ficticio']))->toBe(1)
        ->and($platform->table('tenants')->where('id', $tenant->id)->value('is_synthetic'))->toBe($original);
})->with([true, false]);

test('CA-SEED-009 RN-SEED-09: tampoco el propietario ni la conexión de tenant pueden cambiarla', function (): void {
    $tenant = Tenant::factory()->create(['is_synthetic' => false]);
    $owner = DB::connection('pgsql_owner');

    // El propietario está sujeto a FORCE RLS: necesita el contexto del centro para que el UPDATE alcance la fila.
    $owner->beginTransaction();

    try {
        $owner->selectOne("SELECT set_config('app.tenant_id', ?, true)", [(string) $tenant->id]);
        expect($owner->table('tenants')->where('id', $tenant->id)->count())->toBe(1);

        seedExpectSqlState(
            fn () => $owner->table('tenants')->where('id', $tenant->id)->update(['is_synthetic' => true]),
            '23514',
            'pgsql_owner',
        );
    } finally {
        $owner->rollBack();
    }

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        try {
            DB::transaction(fn () => DB::table('tenants')->where('id', $tenant->id)->update(['is_synthetic' => true]));
        } catch (QueryException) {
            // Rechazado por privilegios o por el disparador.
        }
    });

    expect(DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->value('is_synthetic'))->toBeFalse();
});

test('CA-SEED-032 INV-001: plataforma_app solo ve y actualiza los bloques de su centro; sin contexto, ninguno', function (): void {
    $runId = DB::connection('pgsql_platform')->table('seed_runs')->insertGetId(seedRunRow());
    $a = seedBlockFor($runId, 'concertado');
    $b = seedBlockFor($runId, 'publico');

    expect(DB::table('seed_run_blocks')->count())->toBe(0)
        ->and(DB::table('seed_run_blocks')->update(['status' => 'en_curso']))->toBe(0);

    app(TenantContext::class)->runFor($a['tenant'], function () use ($a, $b): void {
        expect(DB::table('seed_run_blocks')->pluck('id')->all())->toBe([$a['block']])
            ->and(DB::table('seed_run_blocks')->where('id', $b['block'])->update(['status' => 'fallido']))->toBe(0)
            ->and(DB::table('seed_run_blocks')->where('id', $a['block'])->update([
                'status' => 'completado', 'batches_total' => 1, 'batches_done' => 1, 'done_batches' => '[1]',
                'row_counts' => '{"centros":1}', 'block_fingerprint' => 'huella', 'attempts' => 1, 'last_error' => null,
                'started_at' => now(), 'finished_at' => now(), 'updated_at' => now(),
            ]))->toBe(1);
    });

    expect(DB::connection('pgsql_platform')->table('seed_run_blocks')->where('id', $b['block'])->value('status'))->toBe('pendiente');
});

test('CA-SEED-032 INV-001: plataforma_app no puede insertar, borrar ni cambiar las claves de un bloque', function (): void {
    $runId = DB::connection('pgsql_platform')->table('seed_runs')->insertGetId(seedRunRow());
    $a = seedBlockFor($runId, 'concertado');
    $b = seedBlockFor($runId, 'publico');

    app(TenantContext::class)->runFor($a['tenant'], function () use ($a, $b): void {
        foreach ([$a, $b] as $target) {
            seedExpectSqlState(fn () => DB::table('seed_run_blocks')->insert([
                'tenant_id' => $target['tenant'], 'seed_run_tenant_id' => $target['runTenant'], 'block_code' => 'curso',
            ]), '42501');
        }

        seedExpectSqlState(fn () => DB::table('seed_run_blocks')->where('id', $a['block'])->delete(), '42501');

        foreach (['tenant_id' => $b['tenant'], 'seed_run_tenant_id' => $b['runTenant'], 'block_code' => 'otro', 'id' => 999999] as $column => $value) {
            seedExpectSqlState(fn () => DB::table('seed_run_blocks')->where('id', $a['block'])->update([$column => $value]), '42501');
        }

        seedExpectSqlState(fn () => DB::selectOne("SELECT nextval('seed_run_blocks_id_seq')"), '42501');
    });
});

test('CA-SEED-035 RN-SEED-12: plataforma_app no tiene acceso a seed_runs ni a seed_run_tenants', function (string $table): void {
    seedExpectSqlState(fn () => DB::table($table)->count(), '42501');
    seedExpectSqlState(fn () => DB::table($table)->update(['status' => 'fallida']), '42501');
    seedExpectSqlState(fn () => DB::table($table)->delete(), '42501');
    seedExpectSqlState(fn () => DB::table($table)->insert(['status' => 'pendiente']), '42501');
    seedExpectSqlState(fn () => DB::selectOne("SELECT nextval('{$table}_id_seq')"), '42501');
})->with(['seed_runs', 'seed_run_tenants']);

test('CA-SEED-032 INV-001: la FK compuesta rechaza un bloque que cuelga del centro de otra fila, también para la plataforma', function (): void {
    $runId = DB::connection('pgsql_platform')->table('seed_runs')->insertGetId(seedRunRow());
    $a = seedBlockFor($runId, 'concertado');
    $b = seedBlockFor($runId, 'publico');

    seedExpectSqlState(fn () => DB::connection('pgsql_platform')->table('seed_run_blocks')->insert([
        'tenant_id' => $a['tenant'], 'seed_run_tenant_id' => $b['runTenant'], 'block_code' => 'curso',
    ]), '23503', 'pgsql_platform');

    // Unicidad (tenant_id, seed_run_tenant_id, block_code).
    seedExpectSqlState(fn () => DB::connection('pgsql_platform')->table('seed_run_blocks')->insert([
        'tenant_id' => $a['tenant'], 'seed_run_tenant_id' => $a['runTenant'], 'block_code' => 'centros',
    ]), '23505', 'pgsql_platform');
});

test('CA-SEED-038: no puede haber dos ejecuciones activas; las terminadas no estorban', function (string $first, string $second): void {
    $platform = DB::connection('pgsql_platform');
    $platform->table('seed_runs')->insert(seedRunRow('completada'));
    $platform->table('seed_runs')->insert(seedRunRow('fallida'));
    $platform->table('seed_runs')->insert(seedRunRow($first));

    seedExpectSqlState(fn () => $platform->table('seed_runs')->insert(seedRunRow($second)), '23505', 'pgsql_platform');
})->with([['pendiente', 'pendiente'], ['pendiente', 'en_curso'], ['en_curso', 'pendiente']]);

test('CA-SEED-035 CA-SEED-037: los CHECK rechazan volumen, estados, contadores y JSON fuera de rango', function (): void {
    $platform = DB::connection('pgsql_platform');
    $runId = $platform->table('seed_runs')->insertGetId(seedRunRow('completada'));
    $a = seedBlockFor($runId, 'concertado');

    $invalid = [
        ['seed_runs', $runId, ['volume' => 'enorme']],
        ['seed_runs', $runId, ['status' => 'otra']],
        ['seed_run_tenants', $a['runTenant'], ['status' => 'otra']],
        ['seed_run_tenants', $a['runTenant'], ['student_count' => -1]],
        ['seed_run_tenants', $a['runTenant'], ['purge_report' => '[]']],
        ['seed_run_blocks', $a['block'], ['status' => 'otra']],
        ['seed_run_blocks', $a['block'], ['batches_total' => -1]],
        ['seed_run_blocks', $a['block'], ['attempts' => -1]],
        ['seed_run_blocks', $a['block'], ['batches_done' => 1]],
        ['seed_run_blocks', $a['block'], ['done_batches' => '{}']],
        ['seed_run_blocks', $a['block'], ['row_counts' => '[]']],
    ];

    foreach ($invalid as [$table, $id, $values]) {
        seedExpectSqlState(fn () => $platform->table($table)->where('id', $id)->update($values), '23514', 'pgsql_platform');
    }
});

test('CA-SEED-009 CLAUDE.md §9: las migraciones de REQ-SEED revierten y se vuelven a aplicar', function (): void {
    $columns = database_path('migrations/2026_12_23_100000_add_is_synthetic_to_tenants.php');
    $tables = database_path('migrations/2026_12_23_100100_create_seed_tables.php');
    $owner = DB::connection('pgsql_owner');
    $schema = Schema::connection('pgsql_owner');

    // DDL transaccional: todo se revierte al final y la base de test queda como estaba.
    $owner->beginTransaction();

    try {
        (require $tables)->down();
        (require $columns)->down();

        expect($schema->hasTable('seed_runs'))->toBeFalse()
            ->and($schema->hasTable('seed_run_tenants'))->toBeFalse()
            ->and($schema->hasTable('seed_run_blocks'))->toBeFalse()
            ->and($schema->hasColumn('tenants', 'is_synthetic'))->toBeFalse()
            ->and($owner->selectOne("SELECT to_regprocedure('app.reject_tenant_synthetic_change()') AS f")->f)->toBeNull();

        (require $columns)->up();
        (require $tables)->up();

        expect($schema->hasTable('seed_run_blocks'))->toBeTrue()
            ->and($schema->hasColumn('tenants', 'is_synthetic'))->toBeTrue();
    } finally {
        $owner->rollBack();
    }
});
