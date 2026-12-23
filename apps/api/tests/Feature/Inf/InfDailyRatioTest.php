<?php

use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Modules\Inf\Infrastructure\Jobs\RecordDailyRatios;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AlumTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a2), funcional.md §13.2.2 punto 7, api.md §1.6, operacion.md §4, CA-INF-012, CA-INF-103, RN-INF-09,
// OPEN-INF-26, -33, -34, INV-001, INV-002, INV-003, INV-012, INV-015: registro diario de ratio.

beforeEach(function (): void {
    $this->travelTo('2026-10-15 03:00:00');
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Grupos A y B con tramo, máximo 1 y la plaza de A ocupada por «Primero». */
function infDayWorld(string $slug, bool $contracted = true): array
{
    $s = Inf::world($slug, $contracted);

    if ($contracted) {
        Inf::mark($s);
        Inf::band($s, $s['groupA']);
        Inf::band($s, $s['groupB']);
        $s['rule'] = Inf::rule($s, 1);
    }

    $s['first'] = Inf::enroll($s, $s['groupA'], 'Primero');

    return $s;
}

function infDayRun(): void
{
    // Como el planificador: sin sesión de usuario.
    resetSessionState();
    test()->artisan('inf:record-daily-ratios')->assertSuccessful();
}

/** @return list<array<string, mixed>> */
function infDayList(array $s, string $query = ''): array
{
    return Inf::send($s, 'GET', "/infant-ratio-records?academic_year={$s['year']->public_id}{$query}")->assertOk()->json('data');
}

/** @return array<string, mixed> */
function infDayRow(array $s, string $group): array
{
    return infDayList($s, "&group={$group}")[0];
}

function infDayCount(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('infant_ratio_records')->count());
}

function infDayAudits(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('audit_logs')->where('auditable_type', 'infant_ratio_record')->count());
}

test('CA-INF-012: dos ejecuciones el mismo día dejan un registro por grupo y fecha, con ocupación, máximo y marca de excedido', function (): void {
    $s = infDayWorld('inf-day-twice');

    infDayRun();
    infDayRun();

    expect(infDayCount($s))->toBe(2)->and(infDayAudits($s))->toBe(2);
    expect(infDayRow($s, $s['groupA']))->toMatchArray(['record_date' => '2026-10-15', 'age_band' => '1-2', 'active_enrollments' => 1, 'max_allowed' => 1, 'exception_places' => 0, 'exceeded' => false]);
    expect(infDayRow($s, $s['groupB']))->toMatchArray(['active_enrollments' => 0, 'max_allowed' => 1, 'exceeded' => false]);

    $this->travelTo('2026-10-16 03:00:00');
    infDayRun();

    expect(infDayCount($s))->toBe(4);
});

test('CA-INF-103: cuenta la baja a futuro y no la matrícula a futuro, deja auditoría y no duplica; sin regla no hay exceso', function (): void {
    $s = infDayWorld('inf-day-dates');
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$s['rule']}", ['max_students_per_group' => 2])->assertOk();
    Inf::send($s, 'POST', "/enrollments/{$s['first']}/withdrawal", ['withdrawn_on' => '2026-11-15', 'withdrawal_reason' => 'traslado'])->assertOk();
    Inf::enroll($s, $s['groupA'], 'Futuro', '2026-11-01');
    Inf::send($s, 'DELETE', "/infant-ratio-rules/{$s['rule']}")->assertNoContent();

    infDayRun();
    infDayRun();

    expect(infDayRow($s, $s['groupA']))->toMatchArray(['active_enrollments' => 1, 'max_allowed' => null, 'exceeded' => false])
        ->and(infDayCount($s))->toBe(2)->and(infDayAudits($s))->toBe(2);

    $audit = app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('audit_logs')->where('auditable_type', 'infant_ratio_record')->first());
    expect($audit->event)->toBe('created')->and($audit->actor_user_id)->toBeNull();
});

test('CA-INF-012: excedido solo por encima del máximo más las plazas de excepción consumidas (OPEN-INF-34)', function (): void {
    $s = infDayWorld('inf-day-exceptions');
    // Grupo A: 2 de 1 con una excepción consumida.
    Inf::grant($s, $s['groupA'])->assertCreated();
    Inf::enroll($s, $s['groupA'], 'Excepcion');
    // Grupo B: 2 de 1 sin excepción (la regla se baja por debajo de la ocupación, RN-INF-08).
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$s['rule']}", ['max_students_per_group' => 2])->assertOk();
    Inf::enroll($s, $s['groupB'], 'UnoB');
    Inf::enroll($s, $s['groupB'], 'DosB');
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$s['rule']}", ['max_students_per_group' => 1])->assertOk();

    infDayRun();

    expect(infDayRow($s, $s['groupA']))->toMatchArray(['active_enrollments' => 2, 'max_allowed' => 1, 'exception_places' => 1, 'exceeded' => false])
        ->and(infDayRow($s, $s['groupB']))->toMatchArray(['active_enrollments' => 2, 'max_allowed' => 1, 'exception_places' => 0, 'exceeded' => true])
        ->and(array_column(array_column(infDayList($s, '&exceeded=true'), 'group'), 'public_id'))->toBe([$s['groupB']]);
});

test('CA-INF-103: la excepción consumida por una matrícula aún no iniciada no oculta un exceso (#985)', function (): void {
    $s = infDayWorld('inf-day-future-exception');
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$s['rule']}", ['max_students_per_group' => 2])->assertOk();
    Inf::enroll($s, $s['groupA'], 'Segundo');
    Inf::grant($s, $s['groupA'])->assertCreated();
    Inf::enroll($s, $s['groupA'], 'Futuro', '2026-10-17');
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$s['rule']}", ['max_students_per_group' => 1])->assertOk();

    infDayRun();

    expect(infDayRow($s, $s['groupA']))->toMatchArray(['active_enrollments' => 2, 'max_allowed' => 1, 'exception_places' => 0, 'exceeded' => true]);

    // Desde su inicio, la matrícula cuenta y su plaza de excepción también.
    $this->travelTo('2026-10-17 03:00:00');
    infDayRun();

    expect(infDayList($s, "&group={$s['groupA']}")[0])->toMatchArray(['active_enrollments' => 3, 'exception_places' => 1, 'exceeded' => true]);
});

test('CA-INF-012: solo centros con inf contratado; el comando encola un trabajo por centro con la fecha de su zona', function (): void {
    $with = infDayWorld('inf-day-with');
    $without = infDayWorld('inf-day-without', false);

    Queue::fake();
    // 23:30 UTC del 15 es ya el 16 en Madrid.
    $this->travelTo('2026-10-15 23:30:00');
    infDayRun();

    Queue::assertPushed(RecordDailyRatios::class, 1);
    Queue::assertPushed(RecordDailyRatios::class, fn (RecordDailyRatios $job): bool => $job->tenantId === $with['tenant']->id
        && $job->date === '2026-10-16' && $job->tries === 3 && $job->queue === null);
});

test('CA-INF-103: el fallo de un centro no impide los demás y el comando termina en error', function (): void {
    $broken = infDayWorld('inf-day-broken');
    $ok = infDayWorld('inf-day-ok');

    InfantRatioRecord::creating(function () use ($broken): void {
        if (app(TenantContext::class)->tenantId() === $broken['tenant']->id) {
            throw new RuntimeException('Fallo simulado');
        }
    });

    $this->artisan('inf:record-daily-ratios')->assertFailed();

    expect(infDayCount($ok))->toBe(2)->and(infDayCount($broken))->toBe(0);
});

test('api.md §1.6: filtros por grupo y fechas, orden, paginación y parámetros no válidos', function (): void {
    $s = infDayWorld('inf-day-list');
    infDayRun();
    $this->travelTo('2026-10-16 03:00:00');
    infDayRun();

    expect(array_column(infDayList($s, "&group={$s['groupA']}"), 'record_date'))->toBe(['2026-10-16', '2026-10-15'])
        ->and(array_column(infDayList($s, "&group={$s['groupA']}&sort=record_date"), 'record_date'))->toBe(['2026-10-15', '2026-10-16'])
        ->and(infDayList($s, '&from=2026-10-16'))->toHaveCount(2)
        ->and(infDayList($s, '&to=2026-10-15'))->toHaveCount(2)
        ->and(infDayList($s, '&exceeded=false'))->toHaveCount(4)
        ->and(infDayList($s, "&group={$s['groupPri']}"))->toBe([]);

    Inf::send($s, 'GET', "/infant-ratio-records?academic_year={$s['year']->public_id}&per_page=3&page=2")->assertOk()
        ->assertJsonPath('meta.total', 4)->assertJsonCount(1, 'data');

    foreach (['exceeded=1', 'sort=group', 'from=ayer', 'to=2026-13-01', 'per_page=101', 'group=x'] as $query) {
        Inf::send($s, 'GET', "/infant-ratio-records?academic_year={$s['year']->public_id}&{$query}")->assertStatus(422);
    }

    Inf::send($s, 'GET', '/infant-ratio-records')->assertStatus(422);
    Inf::send($s, 'POST', '/infant-ratio-records', [])->assertStatus(405);
});

test('INV-001 / INV-002: otro centro no ve los registros y sin ciclo_infantil.leer es 403', function (): void {
    $a = infDayWorld('inf-day-a');
    infDayRun();
    $b = Inf::world('inf-day-b');

    expect(infDayList($b))->toBe([]);
    Inf::send($b, 'GET', "/infant-ratio-records?academic_year={$a['year']->public_id}")->assertNotFound();

    $teacher = AlumTestHelpers::userWith($a['tenant'], $a['admin'], 'sinciclo', ['estructura_academica.leer']);
    Inf::send($a, 'GET', "/infant-ratio-records?academic_year={$a['year']->public_id}", [], $teacher)->assertForbidden();
});

test('operacion.md §4: la tarea está programada una vez al día a las 03:00 UTC', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'inf:record-daily-ratios'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 3 * * *')->and((string) $event->timezone)->toBe('UTC');
});
