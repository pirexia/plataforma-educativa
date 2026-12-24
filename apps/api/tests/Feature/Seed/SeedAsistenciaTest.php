<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Seed\Blocks\AsistenciaBlock;
use Tests\Support\Seed\ConventionVerifier;
use Tests\Support\Seed\DemoProfile;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED 1.15b-c T1: bloque `asistencia`. La generación es cara: un test genera dos centros una vez.
 */

const SEED_ATTENDANCE_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado,asistencia';

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('CA-SEED-051 RN-SEED-46: con el primer trimestre sin terminar, el bloque fechado se rechaza antes de escribir', function (array $options, string $today): void {
    $this->travelTo($today);
    [$code, $output] = seedCommand($options);

    expect($code)->toBe(2)->and($output)->toContain('asistencia', '-12-22');

    foreach (['seed_runs', 'tenants'] as $table) {
        expect(DB::connection('pgsql_platform')->table($table)->count())->toBe(0);
    }
})->with([
    'curso en marcha' => [['--academic-year' => '2025'], '2025-10-15 12:00:00'],
    'el último día del trimestre' => [['--academic-year' => '2025'], '2025-12-22 12:00:00'],
    'curso futuro' => [['--academic-year' => '2030', '--blocks' => SEED_ATTENDANCE_BLOCKS], '2026-03-01 12:00:00'],
]);

test('CA-SEED-051 RN-SEED-46 OPEN-SEED-21: el curso por defecto es el último con el primer trimestre terminado, y ampliar con asistencia un curso sin terminar se rechaza', function (): void {
    foreach (['2025-12-22 12:00:00' => '2024', '2025-12-23 12:00:00' => '2025'] as $today => $expected) {
        $this->travelTo($today);
        expect(seedCommand(['--seed' => '5', '--blocks' => 'centros', '--sync' => true])[0])->toBe(0);
        $platform = DB::connection('pgsql_platform');
        expect($platform->table('seed_runs')->value('reference_academic_year'))->toBe($expected);
        seedReset(0);
    }

    expect(seedCommand(['--seed' => '5', '--academic-year' => '2030', '--profiles' => 'demo-publico', '--blocks' => 'centros,curso', '--sync' => true])[0])->toBe(0);
    $platform = DB::connection('pgsql_platform');
    $run = $platform->table('seed_runs')->first();

    expect(seedCommand(['--run' => $run->public_id, '--blocks' => 'personal,estructura,inf,alumnado,asistencia', '--sync' => true])[0])->toBe(2)
        ->and($platform->table('seed_run_blocks')->count())->toBe(2)
        ->and($platform->table('seed_runs')->value('status'))->toBe('completada');
});

test('CA-SEED-050 CA-SEED-053 RN-SEED-22 RN-SEED-45 INV-001 INV-003: asistencia deja pases del primer trimestre, con los dos modos, marcas, justificadas y alertas', function (): void {
    Mail::fake();
    $options = ['--seed' => '4242', '--academic-year' => '2025', '--blocks' => SEED_ATTENDANCE_BLOCKS, '--sync' => true];
    $started = microtime(true);
    [$code, $output] = seedCommand(['--profiles' => 'demo-publico,demo-privado', ...$options]);
    fwrite(STDERR, sprintf("\n[seed] dos centros hasta asistencia: %.1f s\n", microtime(true) - $started));

    // El verificador (incluida la convención de nombres y correos, `CA-SEED-053`) corre dentro del comando.
    expect($output)->not->toContain('asistencia.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    $platform = DB::connection('pgsql_platform');

    foreach ($platform->table('tenants')->get() as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);
        $block = $platform->table('seed_run_blocks')->where('tenant_id', $tenant->id)->where('block_code', 'asistencia')->first();
        $seconds = strtotime($block->finished_at) - strtotime($block->started_at);
        fwrite(STDERR, "\n[seed] {$tenant->slug}: {$block->row_counts} en {$block->batches_total} lotes, {$seconds} s\n");

        // Días lectivos del primer trimestre.
        $dates = $of('attendance_rolls')->distinct()->pluck('roll_date');
        expect($dates)->not->toBeEmpty()
            ->and($dates->filter(fn (string $d): bool => $d < '2025-09-08' || $d > '2025-12-22' || (int) date('N', strtotime($d)) > 5)->all())->toBe([]);

        // Ningún grupo mezcla los dos modos en una fecha y el centro usa los dos.
        $mixed = $of('attendance_rolls')->groupBy('group_id', 'roll_date')
            ->havingRaw('count(distinct (timetable_session_id is null)) > 1')->select('group_id')->get();
        expect($mixed)->toBeEmpty()
            ->and($of('attendance_rolls')->whereNull('timetable_session_id')->exists())->toBeTrue()
            ->and($of('attendance_rolls')->whereNotNull('timetable_session_id')->exists())->toBeTrue()
            // Los pases de sesión los hace su docente.
            ->and($of('attendance_rolls')->join('timetable_sessions as s', 's.id', '=', 'attendance_rolls.timetable_session_id')
                ->join('teaching_assignments as ta', 'ta.id', '=', 's.teaching_assignment_id')
                ->whereColumn('attendance_rolls.taken_by', '<>', 'ta.user_id')->count())->toBe(0);

        expect($of('attendance_marks')->where('mark_type', 'falta')->exists())->toBeTrue()
            ->and($of('attendance_marks')->where('mark_type', 'retraso')->exists())->toBeTrue()
            ->and($of('attendance_marks')->whereNotNull('justified_at')->exists())->toBeTrue()
            ->and($of('attendance_marks')->whereNull('justified_at')->exists())->toBeTrue()
            ->and($of('attendance_settings')->value('unjustified_absence_threshold'))->toBe(AsistenciaBlock::THRESHOLD)
            ->and($of('attendance_alerts')->exists())->toBeTrue()
            // `CA-SEED-014`: las alertas no avisan a las familias (ni en la aplicación ni por correo).
            ->and($of('notifications')->count())->toBe(0)
            ->and($of('notification_deliveries')->count())->toBe(0)
            // `INV-003`: cada alta queda auditada con actor de consola.
            ->and($of('audit_logs')->where('auditable_type', 'attendance_roll')->where('event', 'created')->where('actor_type', 'console')->count())
            ->toBe($of('attendance_rolls')->count());
    }

    // `INV-001`: ninguna marca apunta a una matrícula o a un pase de otro centro.
    expect($platform->table('attendance_marks as m')->join('attendance_rolls as r', 'r.id', '=', 'm.roll_id')
        ->join('enrollments as e', 'e.id', '=', 'm.enrollment_id')
        ->whereRaw('(r.tenant_id <> m.tenant_id or e.tenant_id <> m.tenant_id)')->count())->toBe(0);

    // `CA-SEED-053`: el verificador detecta un nombre o un correo de fuera de los catálogos.
    $tenant = $platform->table('tenants')->where('slug', 'demo-publico')->first();
    $person = $platform->table('people')->where('tenant_id', $tenant->id)->orderByDesc('id')->value('id');
    $platform->table('people')->where('id', $person)->update(['family_name_1' => 'Apellidoajeno', 'contact_email' => 'ajeno@ajeno.test']);
    $found = app(TenantContext::class)->runFor($tenant->id, fn (): array => app(ConventionVerifier::class)->violations($tenant->id, DemoProfile::Publico));

    expect($found)->toContain('people.name_outside_catalog(1)', 'people.email_domain(1)');

    // `RN-SEED-23`: la misma semilla vuelve a dar la misma huella.
    $fingerprint = fn (): ?string => $platform->table('seed_run_blocks as b')->join('tenants as t', 't.id', '=', 'b.tenant_id')
        ->where('t.slug', 'demo-publico')->where('b.block_code', 'asistencia')->value('b.block_fingerprint');
    $first = $fingerprint();
    seedReset(0);

    expect(seedCommand(['--profiles' => 'demo-publico', ...$options])[0])->toBe(0)
        ->and($fingerprint())->toBe($first)->and($first)->not->toBeNull();
});
