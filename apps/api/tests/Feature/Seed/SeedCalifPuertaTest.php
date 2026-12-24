<?php

use App\Models\User;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AcadTimetableHelpers;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED 1.15b-c T2: bloques `calif` y `puerta`. La generación es cara: un test genera dos centros una vez.
 */

const SEED_CALIF_PUERTA_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado,familias,calif,puerta';

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('CA-SEED-051 RN-SEED-46: con el primer trimestre sin terminar, puerta se rechaza antes de escribir', function (): void {
    $this->travelTo('2025-10-15 12:00:00');
    [$code, $output] = seedCommand(['--academic-year' => '2025']);

    expect($code)->toBe(2)->and($output)->toContain('puerta')
        ->and(DB::connection('pgsql_platform')->table('tenants')->count())->toBe(0);
});

test('CA-SEED-052 CA-SEED-053 RN-SEED-22 RN-SEED-23 RN-SEED-45 INV-001 INV-002 INV-003: calif deja notas de la primera evaluación abierta que el docente ve y el ajeno no, y puerta deja salidas del primer trimestre', function (): void {
    Mail::fake();
    $options = ['--seed' => '4242', '--academic-year' => '2025', '--blocks' => SEED_CALIF_PUERTA_BLOCKS, '--sync' => true];
    $started = microtime(true);
    // `demo-publico` no contrata `prl`: `puerta` se omite.
    [$code, $output] = seedCommand(['--profiles' => 'demo-publico,demo-privado', ...$options]);
    fwrite(STDERR, sprintf("\n[seed] dos centros hasta calif y puerta: %.1f s\n", microtime(true) - $started));

    // El verificador (incluidos `calif.*`, `puerta.*` y la convención de nombres y correos) corre dentro del comando.
    expect($output)->not->toContain('calif.')->not->toContain('puerta.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    $platform = DB::connection('pgsql_platform');

    foreach ($platform->table('tenants')->get() as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);

        foreach ($platform->table('seed_run_blocks')->where('tenant_id', $tenant->id)->whereIn('block_code', ['calif', 'puerta'])->orderBy('block_code')->get() as $block) {
            $seconds = $block->status === 'omitido' ? 0 : strtotime($block->finished_at) - strtotime($block->started_at);
            fwrite(STDERR, "\n[seed] {$tenant->slug} {$block->block_code} ({$block->status}): {$block->row_counts} en {$block->batches_total} lotes, {$seconds} s\n");
        }

        expect($of('group_evaluations')->count())->toBe($of('groups')->count())
            // `1.16-b`: un grupo abierto, otro cerrado sin publicar y el resto publicados, con su rastro de cierre.
            ->and($of('group_evaluations')->where('status', 'abierta')->count())->toBe(1)
            ->and($of('group_evaluations')->where('status', 'cerrada')->whereNull('published_at')->count())->toBe(1)
            ->and($of('group_evaluations')->whereNotNull('published_at')->count())->toBe($of('groups')->count() - 2)
            ->and($of('grades')->whereNotNull('numeric_value')->exists() || $of('grades')->whereNotNull('scale_value_id')->exists())->toBeTrue()
            // `INV-003`: cada nota queda auditada con actor de consola.
            ->and($of('audit_logs')->where('auditable_type', 'grade')->where('event', 'created')->where('actor_type', 'console')->count())
            ->toBe($of('grades')->count());

        $movements = $of('student_movements')->count();

        if ($tenant->slug === 'demo-publico') {
            expect($movements)->toBe(0)
                ->and($platform->table('seed_run_blocks')->where('tenant_id', $tenant->id)->where('block_code', 'puerta')->value('status'))->toBe('omitido');

            continue;
        }

        expect($movements)->toBeGreaterThan(0)
            ->and($of('student_movements')->where('occurred_at', '<', '2025-09-08')->count())->toBe(0)
            ->and($of('student_movements')->where('occurred_at', '>', '2025-12-23')->count())->toBe(0)
            ->and($of('audit_logs')->where('auditable_type', 'student_movement')->where('event', 'created')->count())->toBe($movements);
    }

    // `INV-001`: ninguna nota ni salida apunta a filas de otro centro.
    expect($platform->table('grades as g')->join('enrollments as e', 'e.id', '=', 'g.enrollment_id')->whereColumn('e.tenant_id', '<>', 'g.tenant_id')->count())->toBe(0)
        ->and($platform->table('student_movements as m')->join('people as p', 'p.id', '=', 'm.student_person_id')->whereColumn('p.tenant_id', '<>', 'm.tenant_id')->count())->toBe(0);

    // `CA-SEED-052`: por la API, un docente ve las notas de su materia y no las de un grupo ajeno.
    $tenant = $platform->table('tenants')->where('slug', 'demo-publico')->first();
    $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);
    $mine = $of('teaching_assignments')->join('users as u', 'u.id', '=', 'teaching_assignments.user_id')
        ->join('group_subjects as gs', 'gs.id', '=', 'teaching_assignments.group_subject_id')
        ->join('subjects as s', 's.id', '=', 'gs.subject_id')->orderBy('u.email')->first(['u.email', 'teaching_assignments.user_id', 'teaching_assignments.group_id', 's.public_id as subject']);
    $groupsOfTeacher = $of('teaching_assignments')->where('user_id', $mine->user_id)->pluck('group_id')
        ->merge($of('group_tutors')->where('user_id', $mine->user_id)->pluck('group_id'));
    $evaluation = fn (int $groupId): string => $of('group_evaluations')->where('group_id', $groupId)->value('public_id');
    $foreign = $of('groups')->whereNotIn('id', $groupsOfTeacher)->orderBy('id')->value('id');

    $center = Tenant::query()->findOrFail($tenant->id);
    $teacher = app(TenantContext::class)->runFor($tenant->id, fn (): User => User::query()->findOrFail($mine->user_id));
    // La generación síncrona dejó servicios memorizados de otro centro; en producción duran una petición.
    app()->forgetScopedInstances();
    $grid = AcadTimetableHelpers::send($center, $teacher, 'GET', "/group-evaluations/{$evaluation((int) $mine->group_id)}/grades?subject={$mine->subject}")->assertOk();

    expect($grid->json('data.enrollments'))->not->toBeEmpty()
        ->and(collect($grid->json('data.enrollments'))->flatMap(fn (array $row): array => $row['grades'])->filter(
            fn (array $cell): bool => ($cell['value'] ?? $cell['scale_value'] ?? null) !== null,
        ))->not->toBeEmpty();
    AcadTimetableHelpers::send($center, $teacher, 'GET', "/group-evaluations/{$evaluation((int) $foreign)}/grades")->assertNotFound();
    app(TenantContext::class)->leave();
    resetSessionState();

    // `RN-SEED-22`, `-23`: la misma semilla en otra fecha vuelve a dar la misma huella.
    $fingerprints = fn (): array => $platform->table('seed_run_blocks as b')->join('tenants as t', 't.id', '=', 'b.tenant_id')
        ->where('t.slug', 'demo-privado')->whereIn('b.block_code', ['calif', 'puerta'])->orderBy('b.block_code')->pluck('b.block_fingerprint', 'b.block_code')->all();
    $first = $fingerprints();
    seedReset(0);
    // Reloj desplazado pero en marcha: con uno parado (`travelTo`), `familias` no puede ordenar verificación y decisión.
    Carbon::setTestNow(fn (CarbonInterface $now): CarbonInterface => $now->subDays(200));

    expect(seedCommand(['--profiles' => 'demo-privado', ...$options])[0])->toBe(0)
        ->and($fingerprints())->toBe($first)->and($first)->toHaveCount(2)->not->toContain(null);
    Carbon::setTestNow();
});
