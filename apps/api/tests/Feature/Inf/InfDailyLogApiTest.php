<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CursoTestHelpers;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-003 (1.18-b, tramo 2), funcional.md §13.3, api.md §2: endpoints de personal del parte diario. CA-INF-020, -021,
// -025 a -028, -030, -033, -034, -036, -038; RN-INF-30; INV-001, INV-002, INV-003, INV-010, INV-015.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Europe/Madrid'));
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const INF_DAY = '2026-10-19';

/** Centro con los grupos A y B con tramo, un alumno en cada uno y una educadora por grupo. */
function infApiWorld(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::band($s, $s['groupB']);
    $s['a'] = Inf::enroll($s, $s['groupA'], 'Alfa');
    $s['b'] = Inf::enroll($s, $s['groupB'], 'Beta');
    $s['teacherA'] = infTeacher($s, 'educadora_a', $s['groupA']);
    $s['teacherB'] = infTeacher($s, 'educadora_b', $s['groupB']);

    return $s;
}

function infTeacher(array $s, string $code, ?string $group): User
{
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], $code, [
        'agenda_infantil.leer' => 'grupo', 'agenda_infantil.crear' => 'grupo', 'agenda_infantil.actualizar' => 'grupo', 'agenda_infantil.publicar' => 'grupo',
    ]);

    if ($group !== null) {
        Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$group}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();
    }

    return $teacher;
}

/** @param  array<string, mixed>  $extra */
function infEntryBody(string $enrollment, array $extra = [], string $date = INF_DAY): array
{
    return $extra + ['enrollment' => $enrollment, 'date' => $date, 'kind' => 'comida', 'meal_service' => 'comida', 'meal_amount' => 'mitad'];
}

function infDayView(array $s, string $group, ?User $user = null, string $date = INF_DAY): TestResponse
{
    return Inf::send($s, 'GET', "/infant-daily-logs/day?group={$group}&date={$date}", [], $user);
}

/** @param  array<string, mixed>  $body */
function infBulk(array $s, string $group, array $body, User $user, ?string $key = null): TestResponse
{
    return Alum::call($s['tenant'], $user, 'post', '/infant-daily-logs/bulk-entries', $body + ['group' => $group, 'date' => INF_DAY], ['Idempotency-Key' => $key ?? (string) Str::ulid()]);
}

function infCount(array $s, string $table): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table($table)->whereNull('deleted_at')->count());
}

/** @return list<string> matrículas de la lista del día, ordenadas */
function infListed(TestResponse $day): array
{
    return collect($day->json('data'))->pluck('enrollment.public_id')->sort()->values()->all();
}

/** Lo que deja un cambio de grupo ya aplicado. */
function infMove(array $s, string $enrollment, string $group): void
{
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('enrollments')->where('public_id', $enrollment)
        ->update(['group_id' => DB::table('groups')->where('public_id', $group)->value('id')]));
}

function infReads(array $s): int
{
    return count(Alum::audit($s['tenant'], 'infant_group', 'read')) + count(Alum::audit($s['tenant'], 'infant_daily_log', 'read'));
}

test('CA-INF-020 CA-INF-033 §13.3.2 punto 2: el día trae una fila por alumno del grupo, sin bajas efectivas, sin iniciar ni llegados con parte en otro grupo', function (): void {
    $s = infApiWorld('inf-api-day');
    $future = Inf::enroll($s, $s['groupA'], 'Gamma');
    $gone = Inf::enroll($s, $s['groupA'], 'Delta');
    $unstarted = Inf::enroll($s, $s['groupA'], 'Epsilon', '2026-12-01');
    $moved = Inf::enroll($s, $s['groupB'], 'Zeta');
    Inf::send($s, 'POST', "/enrollments/{$future}/withdrawal", ['withdrawn_on' => '2027-02-01', 'withdrawal_reason' => 'traslado'])->assertOk();
    Inf::send($s, 'POST', "/enrollments/{$gone}/withdrawal", ['withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado'])->assertOk();
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($moved), $s['teacherB'])->assertCreated();
    infMove($s, $moved, $s['groupA']);

    $day = infDayView($s, $s['groupA'], $s['teacherA'])->assertOk();

    expect(infListed($day))->toBe(collect([$s['a'], $future])->sort()->values()->all())
        ->and($day->json('data.0.daily_log'))->toBeNull()
        ->and($day->json('data.0.student.display_name'))->toContain('Alfa')
        ->and($day->json('data.0.student.birth_date'))->toBe('2025-03-01')
        ->and(infListed(infDayView($s, $s['groupB'], $s['teacherB'])))->toContain($moved)
        // Otro día, sin parte escrito, ya sale en el grupo de hoy.
        ->and(infListed(infDayView($s, $s['groupA'], $s['teacherA'], '2026-10-16')))->toContain($moved)
        // El día no crea partes.
        ->and(infCount($s, 'infant_daily_logs'))->toBe(1);

    expect($day->json('data'))->each->not->toHaveKey('id');
    infDayView($s, $s['groupA'], $s['teacherA'], '2026-10-21')->assertStatus(422)->assertJsonPath('errors.date.0.code', 'inf.validation.date_in_future');
    infDayView($s, $s['groupPri'], $s['admin'])->assertNotFound();
});

test('CA-INF-021 INV-002: el educador de otro grupo recibe 404 en el día y en toda escritura, y no se escribe nada', function (): void {
    $s = infApiWorld('inf-api-foreign');
    $entry = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['teacherA'])->assertCreated();
    $log = $entry->json('daily_log.public_id');
    $entryId = $entry->json('public_id');
    $other = $s['teacherB'];

    infDayView($s, $s['groupA'], $other)->assertNotFound();
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $other)->assertNotFound();
    Inf::send($s, 'POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => '2026-10-16'], $other)->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'], $other)->assertNotFound();
    Inf::send($s, 'POST', "/infant-daily-logs/{$log}/publication", [], $other)->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-daily-log-entries/{$entryId}", ['meal_amount' => 'todo'], $other)->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-daily-log-entries/{$entryId}", [], $other)->assertNotFound();
    Inf::send($s, 'POST', '/infant-daily-logs/group-publication', ['group' => $s['groupA'], 'date' => INF_DAY], $other)->assertNotFound();
    infBulk($s, $s['groupA'], ['entries' => [['kind' => 'higiene', 'hygiene_kind' => 'panal']]], $other)->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-daily-logs/{$log}", [], $other)->assertForbidden();

    expect(infCount($s, 'infant_daily_logs'))->toBe(1)->and(infCount($s, 'infant_daily_log_entries'))->toBe(1);

    $reader = Alum::userWithScopes($s['tenant'], $s['admin'], 'solo_familia', ['agenda_infantil.leer' => 'unidad_familiar']);
    infDayView($s, $s['groupA'], $reader)->assertNotFound();
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $reader)->assertForbidden();
});

test('INV-001: otro centro recibe 404 al leer, anotar, cambiar, publicar o borrar, y nada cambia', function (): void {
    $a = infApiWorld('inf-api-iso-a');
    $entry = Inf::send($a, 'POST', '/infant-daily-log-entries', infEntryBody($a['a']))->assertCreated();
    $log = $entry->json('daily_log.public_id');
    $b = infApiWorld('inf-api-iso-b');

    infDayView($b, $a['groupA'])->assertNotFound();
    Inf::send($b, 'POST', '/infant-daily-log-entries', infEntryBody($a['a']))->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'])->assertNotFound();
    Inf::send($b, 'POST', "/infant-daily-logs/{$log}/publication")->assertNotFound();
    Inf::send($b, 'DELETE', "/infant-daily-logs/{$log}")->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-daily-log-entries/{$entry->json('public_id')}", ['meal_amount' => 'todo'])->assertNotFound();

    expect(infCount($a, 'infant_daily_logs'))->toBe(1)->and(infCount($b, 'infant_daily_logs'))->toBe(0);
});

test('CA-INF-027 RN-INF-20 a -22 INV-010: vocabulario, campos del tipo, fecha futura y matrícula no activa son 422', function (): void {
    $s = infApiWorld('inf-api-invalid');
    $unstarted = Inf::enroll($s, $s['groupA'], 'Gamma', '2026-12-01');
    $send = fn (array $body): TestResponse => Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $s['teacherA']);
    $cases = [
        ['meal_amount', 'value_invalid', infEntryBody($s['a'], ['meal_amount' => 'muchisimo'])],
        ['meal_amount', 'field_required_for_kind', infEntryBody($s['a'], ['meal_amount' => null])],
        ['supply_item', 'field_not_allowed_for_kind', infEntryBody($s['a'], ['supply_item' => 'otro'])],
        ['kind', 'kind_invalid', infEntryBody($s['a'], ['kind' => 'salud'])],
        ['detail', 'field_required_for_kind', ['enrollment' => $s['a'], 'date' => INF_DAY, 'kind' => 'hito', 'detail' => '  ']],
        ['detail', 'text_too_long', infEntryBody($s['a'], ['detail' => str_repeat('a', 501)])],
        ['sleep_minutes', 'sleep_minutes_invalid', ['enrollment' => $s['a'], 'date' => INF_DAY, 'kind' => 'descanso', 'sleep_minutes' => 1441, 'sleep_quality' => 'bueno']],
        ['occurred_at', 'value_invalid', infEntryBody($s['a'], ['occurred_at' => '25:00'])],
        ['client_ref', 'client_ref_invalid', infEntryBody($s['a'], ['client_ref' => 'no-ulid'])],
        ['date', 'date_in_future', infEntryBody($s['a'], [], '2026-10-21')],
        ['enrollment', 'enrollment_not_active_on_date', infEntryBody($unstarted)],
    ];

    foreach ($cases as [$field, $code, $body]) {
        $send($body)->assertStatus(422)->assertJsonPath("errors.{$field}.0.code", "inf.validation.{$code}");
    }

    expect(infCount($s, 'infant_daily_logs'))->toBe(0)->and(infCount($s, 'infant_daily_log_entries'))->toBe(0);
});

test('REQ-INF-003 RN-INF-28 CA-INF-028 INV-003: alta, cambio, publicación y anotación tras publicar, auditados sin textos', function (): void {
    $s = infApiWorld('inf-api-flow');
    $teacher = $s['teacherA'];
    $created = Inf::send($s, 'POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => INF_DAY, 'mood' => 'contento', 'day_notes' => 'Observacion ficticia'], $teacher)->assertCreated();
    $log = $created->json('public_id');

    expect($created->headers->get('Location'))->toEndWith("/infant-daily-logs/{$log}")
        ->and($created->json('status'))->toBe('borrador')
        ->and(infReads($s))->toBe(0);
    Inf::send($s, 'POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => INF_DAY], $teacher)->assertStatus(422)->assertJsonPath('errors.date.0.code', 'inf.validation.daily_log_exists');

    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", [], $teacher)->assertStatus(422)->assertJsonPath('errors.body.0.code', 'inf.validation.no_changes');
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'eufórico'], $teacher)->assertStatus(422)->assertJsonPath('errors.mood.0.code', 'inf.validation.mood_invalid');
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => null], $teacher)->assertOk()->assertJsonPath('mood', null)->assertJsonPath('day_notes', 'Observacion ficticia');

    $first = Inf::send($s, 'POST', "/infant-daily-logs/{$log}/publication", [], $teacher)->assertOk()->assertJsonPath('status', 'publicado');
    $this->travel(5)->minutes();
    Inf::send($s, 'POST', "/infant-daily-logs/{$log}/publication", [], $teacher)->assertOk()->assertJsonPath('published_at', $first->json('published_at'));

    $entry = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a'], ['detail' => 'Detalle ficticio', 'occurred_at' => '13:05']), $teacher)
        ->assertCreated()->assertJsonPath('daily_log.status', 'publicado')->assertJsonPath('occurred_at', '13:05');
    $entryId = $entry->json('public_id');

    Inf::send($s, 'PATCH', "/infant-daily-log-entries/{$entryId}", ['kind' => 'hito'], $teacher)->assertStatus(422)->assertJsonPath('errors.kind.0.code', 'inf.validation.field_not_editable');
    Inf::send($s, 'PATCH', "/infant-daily-log-entries/{$entryId}", ['sleep_minutes' => 30], $teacher)->assertStatus(422);
    Inf::send($s, 'PATCH', "/infant-daily-log-entries/{$entryId}", ['meal_amount' => 'todo'], $teacher)->assertOk()
        ->assertJsonPath('meal_amount', 'todo')->assertJsonPath('occurred_at', '13:05')->assertJsonPath('detail', 'Detalle ficticio');

    $json = json_encode([Alum::audit($s['tenant'], 'infant_daily_log'), Alum::audit($s['tenant'], 'infant_daily_log_entry')], JSON_THROW_ON_ERROR);
    expect(count(Alum::audit($s['tenant'], 'infant_daily_log_entry', 'created')))->toBe(1)
        ->and(count(Alum::audit($s['tenant'], 'infant_daily_log_entry', 'updated')))->toBe(1)
        ->and($json)->not->toContain('ficticio')->not->toContain('ficticia')->not->toContain('contento')->not->toContain('mitad')->not->toContain('Alfa');

    Inf::send($s, 'DELETE', "/infant-daily-log-entries/{$entryId}", [], $teacher)->assertNoContent();
    Inf::send($s, 'DELETE', "/infant-daily-logs/{$log}")->assertNoContent();
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'])->assertNotFound();

    expect(infCount($s, 'infant_daily_logs'))->toBe(0)->and(infCount($s, 'infant_daily_log_entries'))->toBe(0);
});

test('CA-INF-025 RN-INF-25 RN-INF-26: el masivo salta a los excluidos, es todo o nada, y la publicación de grupo publica los borradores', function (): void {
    $s = infApiWorld('inf-api-bulk');
    $two = Inf::enroll($s, $s['groupA'], 'Gamma');
    $three = Inf::enroll($s, $s['groupA'], 'Delta');
    $four = Inf::enroll($s, $s['groupA'], 'Epsilon');
    $teacher = $s['teacherA'];
    $meal = ['kind' => 'comida', 'meal_service' => 'comida', 'meal_amount' => 'todo'];
    $diaper = ['kind' => 'higiene', 'hygiene_kind' => 'panal'];

    $invalid = infBulk($s, $s['groupA'], ['entries' => [$meal, ['meal_amount' => 'nada-de-nada'] + $meal]], $teacher)->assertStatus(422);
    expect($invalid->json('errors')['entries.1.meal_amount'][0]['code'])->toBe('inf.validation.value_invalid');
    infBulk($s, $s['groupA'], ['entries' => [$meal], 'excluded_enrollments' => [$s['b']]], $teacher)
        ->assertStatus(422)->assertJsonPath('errors.excluded_enrollments.0.code', 'inf.validation.excluded_not_in_group');
    infBulk($s, $s['groupA'], ['entries' => []], $teacher)->assertStatus(422);
    Alum::call($s['tenant'], $teacher, 'post', '/infant-daily-logs/bulk-entries', ['group' => $s['groupA'], 'date' => INF_DAY, 'entries' => [$meal]])->assertStatus(400);
    expect(infCount($s, 'infant_daily_log_entries'))->toBe(0)->and(infCount($s, 'infant_daily_logs'))->toBe(0);

    $done = infBulk($s, $s['groupA'], ['entries' => [$meal, $diaper], 'excluded_enrollments' => [$two, $three]], $teacher)->assertCreated();

    expect($done->json('affected'))->toBe(2)->and($done->json('excluded'))->toBe(2)
        ->and(collect($done->json('daily_logs'))->pluck('enrollment')->sort()->values()->all())->toBe(collect([$s['a'], $four])->sort()->values()->all())
        ->and(infCount($s, 'infant_daily_log_entries'))->toBe(4)
        ->and(infCount($s, 'infant_daily_logs'))->toBe(2);

    Inf::send($s, 'POST', '/infant-daily-logs/group-publication', ['group' => $s['groupA'], 'date' => INF_DAY], $teacher)->assertOk()->assertJsonPath('published', 2);
    Inf::send($s, 'POST', '/infant-daily-logs/group-publication', ['group' => $s['groupA'], 'date' => INF_DAY], $teacher)->assertOk()->assertJsonPath('published', 0);
    expect(infCount($s, 'infant_daily_logs'))->toBe(2)
        ->and(collect(infDayView($s, $s['groupA'], $teacher)->json('data'))->pluck('daily_log.status')->filter()->values()->all())->toBe(['publicado', 'publicado']);
});

test('CA-INF-026 CA-INF-036 RN-INF-27: repetir client_ref o Idempotency-Key no duplica; fuera de alcance, 404, y lo guardado no lleva textos', function (): void {
    $s = infApiWorld('inf-api-idem');
    $teacher = $s['teacherA'];
    $body = infEntryBody($s['a'], ['client_ref' => (string) Str::ulid(), 'detail' => 'Detalle ficticio']);
    $first = Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $teacher)->assertCreated();
    $again = Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $teacher)->assertOk()->assertJsonPath('public_id', $first->json('public_id'));
    expect($again->headers->get('Idempotency-Replayed'))->toBe('true')->and(infReads($s))->toBe(1);
    Inf::send($s, 'POST', '/infant-daily-log-entries', ['meal_amount' => 'todo'] + $body, $teacher)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.client_ref_reused');

    $key = (string) Str::ulid();
    $bulk = ['entries' => [['kind' => 'hito', 'detail' => 'Hito ficticio']]];
    $done = infBulk($s, $s['groupA'], $bulk, $teacher, $key)->assertCreated();
    $replay = infBulk($s, $s['groupA'], $bulk, $teacher, $key)->assertCreated();
    expect($replay->json())->toBe($done->json())
        ->and($replay->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and(infCount($s, 'infant_daily_log_entries'))->toBe(2);

    $stored = app(TenantContext::class)->runFor($s['tenant']->id, fn (): string => (string) DB::table('idempotency_keys')->where('idempotency_key', $key)->value('response_body'));
    expect($stored)->not->toContain('ficticio')->not->toContain('Alfa');

    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupA']}/tutors", ['tutors' => []])->assertOk();
    app()->forgetScopedInstances();
    infBulk($s, $s['groupA'], $bulk, $teacher, $key)->assertNotFound();
});

test('CA-INF-034: un client_ref de una anotación borrada o de un grupo ajeno es 409 sin contenido y no crea nada', function (): void {
    $s = infApiWorld('inf-api-ref');
    $body = infEntryBody($s['a'], ['client_ref' => (string) Str::ulid(), 'detail' => 'Detalle ficticio']);
    $entry = Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $s['teacherA'])->assertCreated()->json('public_id');

    $foreign = Inf::send($s, 'POST', '/infant-daily-log-entries', ['enrollment' => $s['b']] + $body, $s['teacherB'])->assertStatus(409);
    expect($foreign->getContent())->not->toContain('ficticio')->not->toContain($entry);

    Inf::send($s, 'DELETE', "/infant-daily-log-entries/{$entry}", [], $s['teacherA'])->assertNoContent();
    Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $s['teacherA'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.client_ref_reused');

    expect(infCount($s, 'infant_daily_log_entries'))->toBe(0)->and(infCount($s, 'infant_daily_logs'))->toBe(1);
});

test('CA-INF-030 RN-INF-31: tras un cambio de grupo, el parte sigue en el antiguo: su educadora lo alcanza y la nueva no', function (): void {
    $s = infApiWorld('inf-api-move');
    $entry = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['teacherA'])->assertCreated();
    $log = $entry->json('daily_log.public_id');
    infMove($s, $s['a'], $s['groupB']);

    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'], $s['teacherB'])->assertNotFound();
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['teacherB'])->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'], $s['teacherA'])->assertOk()->assertJsonPath('group.name', 'Grupo A');
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['teacherA'])->assertCreated();

    expect(infListed(infDayView($s, $s['groupA'], $s['teacherA'])))->toBe([$s['a']])
        ->and(infListed(infDayView($s, $s['groupB'], $s['teacherB'])))->toBe([$s['b']]);
});

test('CA-INF-038 RN-INF-30: el día, el PATCH y la publicación dejan fila read sin nombres ni textos; un 404 consume cupo sin dejarla; superado, 429', function (): void {
    $s = infApiWorld('inf-api-read');
    $log = Inf::send($s, 'POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => INF_DAY, 'day_notes' => 'Observacion ficticia'], $s['teacherA'])->assertCreated()->json('public_id');
    config(['inf.read_rate_limit' => 3]);

    infDayView($s, $s['groupB'], $s['teacherA'])->assertNotFound();
    expect(infReads($s))->toBe(0);

    infDayView($s, $s['groupA'], $s['teacherA'])->assertOk();
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'], $s['teacherA'])->assertOk();

    $day = Alum::audit($s['tenant'], 'infant_group', 'read');
    $patch = Alum::audit($s['tenant'], 'infant_daily_log', 'read');
    expect($day)->toHaveCount(1)->and($patch)->toHaveCount(1)
        ->and(json_encode([$day, $patch], JSON_THROW_ON_ERROR))->toContain('inf_daily_log_day')->toContain($log)->not->toContain('Alfa')->not->toContain('ficticia')->not->toContain('triste');

    $limited = infDayView($s, $s['groupA'], $s['teacherA'])->assertStatus(429);
    expect($limited->headers->get('Retry-After'))->not->toBeNull()->and($limited->getContent())->not->toContain('Alfa');
});

test('RN-INF-30: si la fila read no se puede escribir, no sale ningún dato', function (): void {
    $s = infApiWorld('inf-api-readfail');
    AuditLog::creating(static function (AuditLog $row): void {
        if ($row->event === 'read') {
            throw new RuntimeException('sin rastro');
        }
    });

    $response = infDayView($s, $s['groupA'], $s['teacherA'])->assertStatus(500);
    expect($response->getContent())->not->toContain('Alfa')->not->toContain($s['a']);
});

// Tramo 3: detalle, histórico y lectura de familia (CA-INF-022 a -024, -029, -031, -037, -038).

/** Unidad familiar, tutor (con el rol `tutor_legal`) y vínculo con el alumno de esa matrícula. */
function infGuardian(array $s, string $enrollment, ?User $tutor = null): array
{
    $personId = app(TenantContext::class)->runFor($s['tenant']->id, fn (): string => DB::table('enrollments as e')
        ->join('students as st', 'st.id', '=', 'e.student_id')->join('people as p', 'p.id', '=', 'st.person_id')
        ->where('e.public_id', $enrollment)->value('p.public_id'));
    $person = Alum::person($s['tenant'], $personId);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U'.Str::random(5));
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor ??= Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor_'.Str::lower(Str::random(5)), ['agenda_infantil.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');

    return ['tutor' => $tutor, 'link' => $link];
}

function infStudentOf(array $s, string $enrollment): string
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): string => DB::table('enrollments as e')
        ->join('students as st', 'st.id', '=', 'e.student_id')->where('e.public_id', $enrollment)->value('st.public_id'));
}

function infHistory(array $s, string $query, User $user): TestResponse
{
    return Inf::send($s, 'GET', "/infant-daily-logs?{$query}", [], $user);
}

test('CA-INF-022 CA-INF-023 CA-INF-024 CA-INF-031: la familia solo lee lo publicado de su hijo, sin client_ref, y no escribe', function (): void {
    $s = infApiWorld('inf-api-family');
    $sibling = Inf::enroll($s, $s['groupA'], 'Gamma');
    $body = infEntryBody($s['a'], ['client_ref' => (string) Str::ulid()]);
    $log = Inf::send($s, 'POST', '/infant-daily-log-entries', $body, $s['teacherA'])->assertCreated()->json('daily_log.public_id');
    $other = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($sibling), $s['teacherA'])->assertCreated()->json('daily_log.public_id');
    ['tutor' => $family, 'link' => $link] = infGuardian($s, $s['a']);
    $student = infStudentOf($s, $s['a']);

    Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $family)->assertNotFound();
    expect(infHistory($s, "student={$student}", $family)->assertOk()->json('data'))->toBe([])
        ->and(infHistory($s, "student={$student}&status=borrador", $family)->assertOk()->json('data'))->toBe([]);

    Inf::send($s, 'POST', '/infant-daily-logs/group-publication', ['group' => $s['groupA'], 'date' => INF_DAY], $s['teacherA'])->assertOk();

    $detail = Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $family)->assertOk()->assertJsonPath('status', 'publicado');
    expect($detail->json('entries.0'))->not->toHaveKey('client_ref')
        ->and($detail->json('student.public_id'))->toBe($student);
    Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $s['teacherA'])->assertOk()->assertJsonPath('entries.0.client_ref', $body['client_ref']);
    Inf::send($s, 'GET', "/infant-daily-logs/{$other}", [], $family)->assertNotFound();
    expect(collect(infHistory($s, "student={$student}", $family)->json('data'))->pluck('public_id')->all())->toBe([$log])
        ->and(collect(infHistory($s, "group={$s['groupA']}", $family)->assertOk()->json('data'))->pluck('public_id')->all())->toBe([$log])
        ->and(infHistory($s, 'student='.infStudentOf($s, $sibling), $family)->json('data'))->toBe([]);

    Inf::send($s, 'POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => '2026-10-16'], $family)->assertForbidden();
    Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $family)->assertForbidden();
    Inf::send($s, 'PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste'], $family)->assertForbidden();
    Inf::send($s, 'POST', "/infant-daily-logs/{$log}/publication", [], $family)->assertForbidden();
    Inf::send($s, 'DELETE', "/infant-daily-logs/{$log}", [], $family)->assertForbidden();
    infDayView($s, $s['groupA'], $family)->assertNotFound();

    $stranger = infGuardian($s, $s['b'])['tutor'];
    Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $stranger)->assertNotFound();
    Fam::call($s['tenant'], $s['admin'], 'post', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $family)->assertNotFound();
    expect(infHistory($s, "student={$student}", $family)->json('data'))->toBe([]);

    Inf::send($s, 'DELETE', "/infant-daily-logs/{$other}")->assertNoContent();
    Inf::send($s, 'GET', "/infant-daily-logs/{$other}")->assertNotFound();
});

test('CA-INF-037: sin la categoría salud no hay partes; un docente que además es tutor ve su grupo y solo lo publicado de su hijo', function (): void {
    $s = infApiWorld('inf-api-both');
    $mine = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['teacherA'])->assertCreated()->json('daily_log.public_id');
    $child = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['b']), $s['teacherB'])->assertCreated()->json('daily_log.public_id');
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'docente_madre', ['agenda_infantil.leer' => 'grupo']);
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => $teacher->roles()->attach(Role::query()->where('code', 'tutor_legal')->value('id')));
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupA']}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();
    ['link' => $link] = infGuardian($s, $s['b'], $teacher);

    Inf::send($s, 'GET', "/infant-daily-logs/{$mine}", [], $teacher)->assertOk();
    Inf::send($s, 'GET', "/infant-daily-logs/{$child}", [], $teacher)->assertNotFound();
    Inf::send($s, 'POST', "/infant-daily-logs/{$child}/publication", [], $s['teacherB'])->assertOk();
    $view = Inf::send($s, 'GET', "/infant-daily-logs/{$child}", [], $teacher)->assertOk();
    expect($view->json('entries.0'))->not->toHaveKey('client_ref');

    Fam::call($s['tenant'], $s['admin'], 'patch', "/guardian-links/{$link}", ['restricted_categories' => ['salud']])->assertOk();
    Inf::send($s, 'GET', "/infant-daily-logs/{$child}", [], $teacher)->assertNotFound();
});

test('REQ-INF-003: el histórico pagina por cursor en orden descendente, exige filtro y no cruza de centro', function (): void {
    $s = infApiWorld('inf-api-history');

    foreach (['2026-10-15', '2026-10-16', INF_DAY] as $date) {
        Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a'], [], $date), $s['teacherA'])->assertCreated();
    }

    $student = infStudentOf($s, $s['a']);
    $first = infHistory($s, "student={$student}&limit=2", $s['teacherA'])->assertOk()->assertJsonPath('meta.has_more', true);
    $next = infHistory($s, "student={$student}&limit=2&cursor=".urlencode((string) $first->json('meta.next_cursor')), $s['teacherA'])->assertOk()->assertJsonPath('meta.has_more', false);

    expect(collect($first->json('data'))->pluck('log_date')->all())->toBe([INF_DAY, '2026-10-16'])
        ->and(collect($next->json('data'))->pluck('log_date')->all())->toBe(['2026-10-15'])
        ->and(infHistory($s, "group={$s['groupA']}&from=2026-10-16&to=2026-10-16", $s['teacherA'])->json('data'))->toHaveCount(1)
        ->and(infHistory($s, "group={$s['groupA']}&status=publicado", $s['teacherA'])->json('data'))->toBe([])
        ->and(infHistory($s, "student={$student}", $s['teacherB'])->assertOk()->json('data'))->toBe([])
        ->and(infHistory($s, 'student=01ARZ3NDEKTSV4RRFFQ69G5FAV', $s['teacherA'])->assertOk()->json('data'))->toBe([]);

    infHistory($s, 'limit=2', $s['teacherA'])->assertStatus(422)->assertJsonPath('errors.student.0.code', 'inf.validation.filter_required');
    infHistory($s, "student={$student}&limit=61", $s['teacherA'])->assertStatus(422);
    infHistory($s, "student={$student}&cursor=".urlencode((string) $first->json('meta.next_cursor')), $s['teacherA'])->assertOk();
    infHistory($s, "group={$s['groupA']}&cursor=".urlencode((string) $first->json('meta.next_cursor')), $s['teacherA'])->assertStatus(422)->assertJsonPath('errors.cursor.0.code', 'inf.validation.cursor_invalid');
    infHistory($s, "group={$s['groupPri']}", $s['admin'])->assertNotFound();

    $b = infApiWorld('inf-api-history-b');
    infHistory($b, "group={$s['groupA']}", $b['admin'])->assertNotFound();
    expect(infHistory($b, "student={$student}", $b['admin'])->assertOk()->json('data'))->toBe([]);
});

test('CA-INF-029 CA-INF-038 RN-INF-30: detalle e histórico dejan fila read con su finalidad y sin nombres; cupo y fallo cierran', function (): void {
    $s = infApiWorld('inf-api-read-t3');
    $log = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a'], ['detail' => 'Detalle ficticio']), $s['teacherA'])->assertCreated()->json('daily_log.public_id');
    $student = infStudentOf($s, $s['a']);

    Inf::send($s, 'GET', "/infant-daily-logs/{$log}", [], $s['teacherA'])->assertOk();
    infHistory($s, "group={$s['groupA']}", $s['teacherA'])->assertOk();
    infHistory($s, "student={$student}", $s['teacherA'])->assertOk();

    $all = [Alum::audit($s['tenant'], 'infant_daily_log', 'read'), Alum::audit($s['tenant'], 'infant_group', 'read'), Alum::audit($s['tenant'], 'person', 'read')];
    expect($all[0])->toHaveCount(1)->and($all[1])->toHaveCount(1)->and($all[2])->toHaveCount(1)
        ->and(json_encode($all, JSON_THROW_ON_ERROR))->toContain('inf_daily_log_history')->toContain($log)->not->toContain('Alfa')->not->toContain('ficticio');

    config(['inf.read_rate_limit' => 3]);
    foreach (["/infant-daily-logs/{$log}", "/infant-daily-logs?student={$student}"] as $path) {
        $limited = Inf::send($s, 'GET', $path, [], $s['teacherA'])->assertStatus(429);
        expect($limited->headers->get('Retry-After'))->not->toBeNull()->and($limited->getContent())->not->toContain('Alfa');
    }

    config(['inf.read_rate_limit' => 1000]);
    AuditLog::creating(static function (AuditLog $row): void {
        if ($row->event === 'read') {
            throw new RuntimeException('sin rastro');
        }
    });

    foreach (["/infant-daily-logs/{$log}", "/infant-daily-logs?student={$student}"] as $path) {
        $response = Inf::send($s, 'GET', $path, [], $s['teacherA'])->assertStatus(500);
        expect($response->getContent())->not->toContain('Alfa')->not->toContain('ficticio');
    }
});

test('CA-INF-025 RN-INF-26: un fallo a mitad del masivo no deja ni partes ni anotaciones', function (): void {
    $s = infApiWorld('inf-api-atomic');
    Inf::enroll($s, $s['groupA'], 'Gamma');
    $count = 0;
    DailyLogEntry::creating(static function () use (&$count): void {
        if (++$count === 2) {
            throw new RuntimeException('fallo a mitad');
        }
    });

    infBulk($s, $s['groupA'], ['entries' => [['kind' => 'higiene', 'hygiene_kind' => 'panal']]], $s['teacherA'])->assertStatus(500);

    expect($count)->toBe(2)->and(infCount($s, 'infant_daily_logs'))->toBe(0)->and(infCount($s, 'infant_daily_log_entries'))->toBe(0);
});

test('CA-INF-071 RN-INF-70 (#1125): curso cerrado sin curso_historico.leer es 404 o lista vacía; con él se lee y toda escritura es 409', function (): void {
    $s = infApiWorld('inf-api-closed');
    $entry = Inf::send($s, 'POST', '/infant-daily-log-entries', infEntryBody($s['a']), $s['admin'])->assertCreated();
    $log = $entry->json('daily_log.public_id');
    $entryId = $entry->json('public_id');
    $student = infStudentOf($s, $s['a']);
    $reader = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'lector', ['agenda_infantil.leer', 'agenda_infantil.crear', 'agenda_infantil.actualizar', 'agenda_infantil.publicar', 'agenda_infantil.eliminar']);
    resetSessionState();
    test()->actingAs($s['admin']);
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);
    $reads = ["/infant-daily-logs/day?group={$s['groupA']}&date=".INF_DAY, "/infant-daily-logs/{$log}", "/infant-daily-logs?group={$s['groupA']}"];

    foreach ($reads as $path) {
        Inf::send($s, 'GET', $path, [], $reader)->assertNotFound();
        Inf::send($s, 'GET', $path, [], $s['admin'])->assertOk();
    }

    expect(infHistory($s, "student={$student}", $reader)->assertOk()->json('data'))->toBe([])
        ->and(infHistory($s, "student={$student}", $s['admin'])->assertOk()->json('data'))->toHaveCount(1);

    $writes = [
        ['POST', '/infant-daily-logs', ['enrollment' => $s['a'], 'date' => '2026-10-16']],
        ['POST', '/infant-daily-log-entries', infEntryBody($s['a'])],
        ['PATCH', "/infant-daily-logs/{$log}", ['mood' => 'triste']],
        ['PATCH', "/infant-daily-log-entries/{$entryId}", ['meal_amount' => 'todo']],
        ['DELETE', "/infant-daily-log-entries/{$entryId}", []],
        ['POST', "/infant-daily-logs/{$log}/publication", []],
        ['POST', '/infant-daily-logs/group-publication', ['group' => $s['groupA'], 'date' => INF_DAY]],
        ['DELETE', "/infant-daily-logs/{$log}", []],
    ];

    foreach ($writes as [$method, $path, $body]) {
        Inf::send($s, $method, $path, $body, $s['admin'])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    }

    infBulk($s, $s['groupA'], ['entries' => [['kind' => 'higiene', 'hygiene_kind' => 'panal']]], $s['admin'])
        ->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    expect(infCount($s, 'infant_daily_logs'))->toBe(1)->and(infCount($s, 'infant_daily_log_entries'))->toBe(1);
});

test('RN-INF-30 (#1126): grupo no alcanzado igual que inexistente; con student y group la fila es del alumno; solo alumno y vacío, sin fila', function (): void {
    $s = infApiWorld('inf-api-subject');
    $student = infStudentOf($s, $s['a']);
    $rows = fn (): array => [count(Alum::audit($s['tenant'], 'person', 'read')), count(Alum::audit($s['tenant'], 'infant_group', 'read'))];
    $strip = fn (TestResponse $r): array => array_diff_key((array) $r->json(), array_flip(['request_id', 'instance']));

    $foreign = infHistory($s, "group={$s['groupB']}", $s['teacherA'])->assertNotFound();
    $missing = infHistory($s, 'group=01ARZ3NDEKTSV4RRFFQ69G5FAV', $s['teacherA'])->assertNotFound();
    expect($strip($foreign))->toBe($strip($missing));
    ['tutor' => $family] = infGuardian($s, $s['a']);
    infHistory($s, "group={$s['groupB']}", $family)->assertNotFound();
    expect($rows())->toBe([0, 0]);

    expect(infHistory($s, "student={$student}", $s['teacherA'])->assertOk()->json('data'))->toBe([])
        ->and($rows())->toBe([0, 0]);
    expect(infHistory($s, "student={$student}&group={$s['groupA']}", $s['teacherA'])->assertOk()->json('data'))->toBe([])
        ->and($rows())->toBe([1, 0]);
});
