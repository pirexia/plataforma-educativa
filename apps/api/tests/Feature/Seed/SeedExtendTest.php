<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED 1.15b-c T3 (`funcional.md §3.3`): ampliar una ejecución con los bloques operativos, en volumen `full`.
 */

const SEED_EXTEND_BASE_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado,familias';

const SEED_EXTEND_NEW_BLOCKS = ['asistencia', 'calif', 'puerta'];

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('CA-SEED-029 CA-SEED-050 CA-SEED-052 INV-001: añadir asistencia, calif y puerta en volumen full no cambia la huella de los bloques previos', function (): void {
    Mail::fake();
    $started = microtime(true);
    expect(seedCommand([
        '--profiles' => 'demo-concertado', '--seed' => '4242', '--volume' => 'full', '--academic-year' => '2025',
        '--blocks' => SEED_EXTEND_BASE_BLOCKS, '--sync' => true,
    ])[0])->toBe(0);
    fwrite(STDERR, sprintf("\n[seed] full, bloques previos: %.1f s\n", microtime(true) - $started));

    $platform = DB::connection('pgsql_platform');
    $run = $platform->table('seed_runs')->first();
    $blocks = fn (): array => $platform->table('seed_run_blocks')->orderBy('block_code')->pluck('block_fingerprint', 'block_code')->all();
    $before = $blocks();

    expect($before)->toHaveCount(count(explode(',', SEED_EXTEND_BASE_BLOCKS)))->not->toContain(null);

    $started = microtime(true);
    [$code, $output] = seedCommand(['--run' => $run->public_id, '--blocks' => implode(',', SEED_EXTEND_NEW_BLOCKS), '--sync' => true]);
    fwrite(STDERR, sprintf("\n[seed] full, ampliación con los tres bloques: %.1f s\n", microtime(true) - $started));

    // El verificador de todos los bloques corre dentro del comando.
    expect($code)->toBe(0, $output);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    $after = $blocks();

    expect(array_intersect_key($after, $before))->toBe($before)
        ->and(array_keys(array_diff_key($after, $before)))->toBe(SEED_EXTEND_NEW_BLOCKS)
        ->and($platform->table('seed_run_blocks')->where('status', '<>', 'completado')->count())->toBe(0)
        ->and($platform->table('seed_runs')->value('status'))->toBe('completada');

    foreach (SEED_EXTEND_NEW_BLOCKS as $code) {
        $block = $platform->table('seed_run_blocks')->where('block_code', $code)->first();
        fwrite(STDERR, "\n[seed] full {$code}: {$block->row_counts} en {$block->batches_total} lotes\n");
    }

    foreach (['attendance_rolls', 'grades', 'student_movements'] as $table) {
        expect($platform->table($table)->count())->toBeGreaterThan(0, $table);
    }

    // `CA-SEED-014` `RN-SEED-10`: con familias sembradas, las alertas de faltas no avisan a nadie.
    expect($platform->table('attendance_alerts')->count())->toBeGreaterThan(0)
        ->and($platform->table('notifications')->count())->toBe(0)
        ->and($platform->table('notification_deliveries')->count())->toBe(0);
});
