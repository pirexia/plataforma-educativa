<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearStatus;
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

// REQ-INF-004 (1.18-d, tramo 2), funcional.md §13.5, api.md §4: endpoints del plan de adaptación. CA-INF-060 a -066,
// -068, -069; RN-INF-60 a -63, -70, -71; INV-001, INV-002, INV-003, INV-010, INV-015.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Europe/Madrid'));
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const INF_PLAN_SCOPES = [
    'adaptacion_infantil.leer' => 'grupo', 'adaptacion_infantil.crear' => 'grupo', 'adaptacion_infantil.actualizar' => 'grupo', 'adaptacion_infantil.publicar' => 'grupo',
];

/** Centro con los grupos A y B con tramo, un alumno en cada uno y una educadora por grupo. */
function infAdaptWorld(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::band($s, $s['groupB']);
    $s['a'] = Inf::enroll($s, $s['groupA'], 'Alfa');
    $s['b'] = Inf::enroll($s, $s['groupB'], 'Beta');
    $s['teacherA'] = infAdaptTeacher($s, 'educadora_a', $s['groupA']);
    $s['teacherB'] = infAdaptTeacher($s, 'educadora_b', $s['groupB']);

    return $s;
}

function infAdaptTeacher(array $s, string $code, string $group): User
{
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], $code, INF_PLAN_SCOPES);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$group}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();

    return $teacher;
}

/** @return list<array{date: string, planned_entry: string, planned_exit: string}> */
function infDays(string ...$dates): array
{
    return array_map(static fn (string $d): array => ['date' => $d, 'planned_entry' => '09:00', 'planned_exit' => '11:00'], $dates);
}

function infAdaptCreate(array $s, string $enrollment, ?User $user = null, array $dates = ['2026-10-19', '2026-10-21']): TestResponse
{
    return Inf::send($s, 'POST', '/infant-adaptation-plans', ['enrollment' => $enrollment, 'notes' => 'Nota ficticia', 'days' => infDays(...$dates)], $user);
}

/** @return list<array<string, mixed>> */
function infAdaptList(array $s, string $query = '', ?User $user = null): TestResponse
{
    return Inf::send($s, 'GET', "/infant-adaptation-plans?academic_year={$s['year']->public_id}{$query}", [], $user);
}

/** Unidad familiar, tutor y vínculo con el alumno de esa matrícula; devuelve el `public_id` del vínculo. */
function infAdaptLink(array $s, string $enrollment, User $tutor): string
{
    $personId = app(TenantContext::class)->runFor($s['tenant']->id, fn (): string => DB::table('enrollments as e')
        ->join('students as st', 'st.id', '=', 'e.student_id')->join('people as p', 'p.id', '=', 'st.person_id')
        ->where('e.public_id', $enrollment)->value('p.public_id'));
    $person = Alum::person($s['tenant'], $personId);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U'.Str::random(5));
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');

    return Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');
}

function infAdaptReads(array $s): array
{
    $rows = [];

    foreach (['infant_adaptation_plan', 'infant_group', 'person'] as $type) {
        foreach (Alum::audit($s['tenant'], $type, 'read') as $row) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function infAdaptCount(array $s, string $table): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table($table)->whereNull('deleted_at')->count());
}

test('REQ-INF-004 CA-INF-060 RN-INF-60: días repetidos, salida no posterior, fuera del curso, mal formados o ausentes son 422 con su posición y nada se guarda', function (): void {
    $s = infAdaptWorld('inf-ad-valid');
    $send = fn (array $days): TestResponse => Inf::send($s, 'POST', '/infant-adaptation-plans', ['enrollment' => $s['a'], 'days' => $days], $s['teacherA']);

    expect($send(infDays('2026-10-19', '2026-10-19'))->assertStatus(422)->json('errors')['days.1.date'][0]['code'])->toBe('inf.validation.day_duplicated');
    $response = $send([['date' => '2026-10-19', 'planned_entry' => '09:00', 'planned_exit' => '09:00']])->assertStatus(422);
    expect($response->json('errors')['days.0.planned_exit'][0]['code'])->toBe('inf.validation.exit_before_entry');
    expect($send([['date' => '2026-02-30', 'planned_entry' => '9:00', 'planned_exit' => '25:00']])->assertStatus(422)->json('errors'))
        ->toHaveKeys(['days.0.date', 'days.0.planned_entry', 'days.0.planned_exit']);
    expect($send([])->assertStatus(422)->json('errors.days.0.code'))->toBe('inf.validation.days_required');
    expect($send(array_fill(0, 61, infDays('2026-10-19')[0]))->assertStatus(422)->json('errors.days.0.code'))->toBe('inf.validation.days_too_many');
    expect($send(infDays('2026-10-19', '2028-01-10'))->assertStatus(422)->json('errors')['days.1.date'][0]['code'])->toBe('inf.validation.date_outside_academic_year');

    expect(infAdaptCount($s, 'infant_adaptation_plans'))->toBe(0)->and(infAdaptCount($s, 'infant_adaptation_plan_days'))->toBe(0);
});

test('REQ-INF-004 CA-INF-064 CA-INF-065: segundo plan 422; matrícula que empieza la semana próxima, 201 desde ese día y 422 antes o tras la baja', function (): void {
    $s = infAdaptWorld('inf-ad-create');
    $future = Inf::enroll($s, $s['groupA'], 'Gamma', '2026-10-27');

    infAdaptCreate($s, $future, $s['teacherA'], ['2026-10-26', '2026-10-28'])->assertStatus(422)->assertJsonPath('errors.enrollment.0.code', 'inf.validation.enrollment_not_active_on_date');
    $plan = infAdaptCreate($s, $future, $s['teacherA'], ['2026-10-27', '2026-10-28'])->assertCreated();
    expect($plan->json('status'))->toBe('borrador')
        ->and($plan->json('days.0.planned_entry'))->toBe('09:00')
        ->and($plan->json('student.display_name'))->toContain('Gamma')
        ->and($plan->headers->get('Location'))->toEndWith('/infant-adaptation-plans/'.$plan->json('public_id'));
    infAdaptCreate($s, $future, $s['teacherA'], ['2026-11-03'])->assertStatus(422)->assertJsonPath('errors.enrollment.0.code', 'inf.validation.plan_exists');

    Inf::send($s, 'POST', "/enrollments/{$s['a']}/withdrawal", ['withdrawn_on' => '2026-10-30', 'withdrawal_reason' => 'traslado'])->assertOk();
    infAdaptCreate($s, $s['a'], $s['teacherA'], ['2026-10-26', '2026-11-02'])->assertStatus(422)->assertJsonPath('errors.enrollment.0.code', 'inf.validation.enrollment_not_active_on_date');
});

test('REQ-INF-004 CA-INF-063 INV-002: el educador de otro grupo no ve el plan en el listado y recibe 404 en detalle y en toda escritura', function (): void {
    $s = infAdaptWorld('inf-ad-foreign');
    $plan = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated();
    $id = $plan->json('public_id');
    $day = $plan->json('days.0.public_id');
    $other = $s['teacherB'];

    expect(infAdaptList($s, '', $other)->assertOk()->json('data'))->toBe([]);
    infAdaptList($s, "&group={$s['groupA']}", $other)->assertNotFound();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $other)->assertNotFound();
    infAdaptCreate($s, $s['a'], $other)->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'x'], $other)->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-adaptation-plan-days/{$day}", ['evolution' => 'x'], $other)->assertNotFound();
    Inf::send($s, 'POST', "/infant-adaptation-plans/{$id}/publication", [], $other)->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-adaptation-plans/{$id}", [], $other)->assertForbidden();

    $row = infAdaptList($s, '', $s['teacherA'])->assertOk();
    expect($row->json('meta.total'))->toBe(1)
        ->and($row->json('data.0'))->not->toHaveKeys(['notes', 'days', 'id'])
        ->and($row->json('data.0.first_date'))->toBe('2026-10-19')
        ->and($row->json('data.0.last_date'))->toBe('2026-10-21');
});

test('REQ-INF-004 CA-INF-061 RN-INF-71: la familia no ve el borrador; publicado, lo recibe con la evolución y sin salud restringida', function (): void {
    $s = infAdaptWorld('inf-ad-family');
    $parent = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'padre', ['adaptacion_infantil.leer' => 'unidad_familiar']);
    $link = infAdaptLink($s, $s['a'], $parent);
    $plan = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated();
    $id = $plan->json('public_id');

    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $parent)->assertNotFound();
    expect(infAdaptList($s, '', $parent)->assertOk()->json('meta.total'))->toBe(0);
    Inf::send($s, 'POST', "/infant-adaptation-plans/{$id}/publication", [], $s['teacherA'])->assertOk()->assertJsonPath('status', 'publicado');
    Inf::send($s, 'PATCH', "/infant-adaptation-plan-days/{$plan->json('days.0.public_id')}", ['evolution' => 'Evolución ficticia'], $s['teacherA'])->assertOk();

    $seen = Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $parent)->assertOk();
    expect($seen->json('days.0.evolution'))->toBe('Evolución ficticia')->and($seen->json('notes'))->toBe('Nota ficticia');
    // El filtro `status` es solo del personal.
    expect(infAdaptList($s, '&status=borrador', $parent)->json('meta.total'))->toBe(1);
    Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'x'], $parent)->assertForbidden();

    $restrict = fn (array $categories) => Fam::call($s['tenant'], $s['admin'], 'patch', "/guardian-links/{$link}", ['restricted_categories' => $categories])->assertOk();
    $restrict(['salud']);
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $parent)->assertNotFound();
    $restrict([]);
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $parent)->assertOk();
    Fam::call($s['tenant'], $s['admin'], 'post', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $parent)->assertNotFound();
});

test('REQ-INF-004 CA-INF-062 RN-INF-62: un día futuro no se anota; null borra la evolución; el texto no va a la auditoría', function (): void {
    $s = infAdaptWorld('inf-ad-evolution');
    $plan = infAdaptCreate($s, $s['a'], $s['teacherA'], ['2026-10-19', '2026-10-22'])->assertCreated();
    [$past, $future] = [$plan->json('days.0.public_id'), $plan->json('days.1.public_id')];
    $patch = fn (string $day, array $body): TestResponse => Inf::send($s, 'PATCH', "/infant-adaptation-plan-days/{$day}", $body, $s['teacherA']);

    $patch($future, ['evolution' => 'x'])->assertStatus(422)->assertJsonPath('errors.evolution.0.code', 'inf.validation.date_in_future');
    $patch($past, [])->assertStatus(422)->assertJsonPath('errors.evolution.0.code', 'inf.validation.no_changes');
    $patch($past, ['evolution' => str_repeat('a', 2001)])->assertStatus(422);
    $patch($past, ['evolution' => 'Evolución reservada'])->assertOk()->assertJsonPath('evolution', 'Evolución reservada');
    expect($patch($past, ['evolution' => null])->assertOk()->json('evolution_recorded_at'))->toBeNull();
    expect(json_encode(Alum::audit($s['tenant'], 'infant_adaptation_plan_day', 'updated')))->not->toContain('reservada');
});

test('REQ-INF-004 CA-INF-066 §13.5.2 punto 2: un día con evolución no se quita ni se mueve (409 y nada cambia); cambiar su hora conserva public_id y evolución', function (): void {
    $s = infAdaptWorld('inf-ad-calendar');
    $plan = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated();
    $id = $plan->json('public_id');
    $day = $plan->json('days.0.public_id');
    Inf::send($s, 'PATCH', "/infant-adaptation-plan-days/{$day}", ['evolution' => 'Ficticia'], $s['teacherA'])->assertOk();
    $patch = fn (array $body): TestResponse => Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$id}", $body, $s['teacherA']);

    $patch(['notes' => 'Otra', 'days' => infDays('2026-10-20', '2026-10-21')])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.day_has_evolution');
    expect(Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}")->json('notes'))->toBe('Nota ficticia')
        ->and(infAdaptCount($s, 'infant_adaptation_plan_days'))->toBe(2);

    $moved = $patch(['days' => [['date' => '2026-10-19', 'planned_entry' => '10:00', 'planned_exit' => '12:00'], infDays('2026-10-22')[0]]])->assertOk();
    expect($moved->json('days.0.public_id'))->toBe($day)
        ->and($moved->json('days.0.planned_entry'))->toBe('10:00')
        ->and($moved->json('days.0.evolution'))->toBe('Ficticia')
        ->and(array_column($moved->json('days'), 'plan_date'))->toBe(['2026-10-19', '2026-10-22']);

    Inf::send($s, 'PATCH', "/infant-adaptation-plan-days/{$day}", ['evolution' => null], $s['teacherA'])->assertOk();
    $patch(['days' => infDays('2026-10-22')])->assertOk()->assertJsonCount(1, 'days');
    $patch([])->assertStatus(422)->assertJsonPath('errors.body.0.code', 'inf.validation.no_changes');

    // Con la baja ya fijada, las fechas que siguen se corrigen; las nuevas posteriores, no.
    Inf::send($s, 'POST', "/enrollments/{$s['a']}/withdrawal", ['withdrawn_on' => '2026-10-21', 'withdrawal_reason' => 'traslado'])->assertOk();
    $patch(['days' => [['date' => '2026-10-22', 'planned_entry' => '08:00', 'planned_exit' => '09:00']]])->assertOk();
    $patch(['days' => infDays('2026-10-22', '2026-10-23')])->assertStatus(422)->assertJsonPath('errors.enrollment.0.code', 'inf.validation.enrollment_not_active_on_date');
});

test('REQ-INF-004 CA-INF-068 §13.5.2 punto 4: el plan se queda en su grupo; el educador nuevo recibe 422 sin contenido y, eliminado, crea el suyo', function (): void {
    $s = infAdaptWorld('inf-ad-move');
    $id = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('enrollments')->where('public_id', $s['a'])
        ->update(['group_id' => DB::table('groups')->where('public_id', $s['groupB'])->value('id')]));

    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherB'])->assertNotFound();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherA'])->assertOk();
    $again = infAdaptCreate($s, $s['a'], $s['teacherB'])->assertStatus(422)->assertJsonPath('errors.enrollment.0.code', 'inf.validation.plan_exists');
    expect($again->getContent())->not->toContain($id);

    Inf::send($s, 'DELETE', "/infant-adaptation-plans/{$id}")->assertNoContent();
    expect(infAdaptCount($s, 'infant_adaptation_plan_days'))->toBe(0);
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}")->assertNotFound();
    infAdaptCreate($s, $s['a'], $s['teacherB'])->assertCreated();
});

test('REQ-INF-004 CA-INF-069 RN-INF-63: una fila read por grupo de la página, sin nombres ni textos; el 404 consume cupo sin fila; si la fila falla no salen datos', function (): void {
    $s = infAdaptWorld('inf-ad-reads');
    $id = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    infAdaptCreate($s, $s['b'], $s['teacherB'])->assertCreated();
    expect(infAdaptReads($s))->toBe([]);

    infAdaptList($s)->assertOk();
    $rows = infAdaptReads($s);
    expect($rows)->toHaveCount(2)
        ->and(json_encode($rows))->toContain('inf_adaptation_plan')->not->toContain('Alfa')->not->toContain('ficticia');

    // Página vacía sin sujeto: ninguna fila.
    infAdaptList($s, '&page=5')->assertOk();
    expect(infAdaptReads($s))->toHaveCount(2);
    Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'Otra'])->assertOk();
    expect(infAdaptReads($s))->toHaveCount(3);

    config(['inf.read_rate_limit' => 2]);
    Inf::send($s, 'GET', '/infant-adaptation-plans/01HZZZZZZZZZZZZZZZZZZZZZZZ', [], $s['teacherA'])->assertNotFound();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherA'])->assertOk();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherA'])->assertStatus(429)->assertHeader('Retry-After');
    expect(infAdaptReads($s))->toHaveCount(4);
});

test('REQ-INF-004 RN-INF-63: si no se puede escribir la fila read, no salen datos', function (): void {
    $s = infAdaptWorld('inf-ad-readfail');
    $id = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    AuditLog::creating(static function (AuditLog $row): void {
        if ($row->event === 'read') {
            throw new RuntimeException('sin rastro');
        }
    });

    $response = Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherA'])->assertStatus(500);
    expect($response->getContent())->not->toContain('Nota ficticia');
});

test('REQ-INF-004 CA-INF-069 ADR-044: un docente que además es tutor legal ve los de su grupo y solo lo publicado de su hijo', function (): void {
    $s = infAdaptWorld('inf-ad-union');
    $mine = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    $child = infAdaptCreate($s, $s['b'], $s['teacherB'])->assertCreated()->json('public_id');
    $teacher = infAdaptTeacher($s, 'docente_madre', $s['groupA']);
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => $teacher->roles()->attach(Role::query()->where('code', 'tutor_legal')->value('id')));
    infAdaptLink($s, $s['b'], $teacher);

    Inf::send($s, 'GET', "/infant-adaptation-plans/{$mine}", [], $teacher)->assertOk();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$child}", [], $teacher)->assertNotFound();
    expect(array_column(infAdaptList($s, '', $teacher)->json('data'), 'public_id'))->toBe([$mine]);

    Inf::send($s, 'POST', "/infant-adaptation-plans/{$child}/publication", [], $s['teacherB'])->assertOk();
    Inf::send($s, 'GET', "/infant-adaptation-plans/{$child}", [], $teacher)->assertOk();
    expect(array_column(infAdaptList($s, '', $teacher)->json('data'), 'public_id'))->toBe([$mine, $child]);
    Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$child}", ['notes' => 'x'], $teacher)->assertNotFound();
});

test('REQ-INF-004 RN-INF-70: curso cerrado, la escritura no pasa y la lectura es 404 sin curso_historico.leer', function (): void {
    $s = infAdaptWorld('inf-ad-closed');
    $id = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);

    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['teacherA'])->assertNotFound();
    Inf::send($s, 'PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'x'], $s['teacherA'])->assertNotFound();
});

test('REQ-INF-004 RN-INF-70 RN-CURSO-33: quien lee un curso cerrado lee el plan y toda escritura es 409', function (): void {
    $s = infAdaptWorld('inf-ad-closed-read');
    $plan = infAdaptCreate($s, $s['a'], $s['teacherA'])->assertCreated();
    $id = $plan->json('public_id');
    $day = $plan->json('days.0.public_id');
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);

    Inf::send($s, 'GET', "/infant-adaptation-plans/{$id}", [], $s['admin'])->assertOk();

    $writes = [
        ['PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'x']],
        ['PATCH', "/infant-adaptation-plan-days/{$day}", ['evolution' => 'x']],
        ['POST', "/infant-adaptation-plans/{$id}/publication", []],
        ['DELETE', "/infant-adaptation-plans/{$id}", []],
    ];

    foreach ($writes as [$method, $path, $body]) {
        Inf::send($s, $method, $path, $body, $s['admin'])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    }

    infAdaptCreate($s, $s['b'], $s['admin'])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
});

test('REQ-INF-004 INV-001: el centro B no lee ni escribe planes de A', function (): void {
    $a = infAdaptWorld('inf-ad-iso-a');
    $plan = infAdaptCreate($a, $a['a'], $a['teacherA'])->assertCreated();
    $id = $plan->json('public_id');
    $day = $plan->json('days.0.public_id');
    $b = infAdaptWorld('inf-ad-iso-b');

    Inf::send($b, 'GET', "/infant-adaptation-plans/{$id}")->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-adaptation-plans/{$id}", ['notes' => 'x'])->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-adaptation-plan-days/{$day}", ['evolution' => 'x'])->assertNotFound();
    Inf::send($b, 'POST', "/infant-adaptation-plans/{$id}/publication")->assertNotFound();
    Inf::send($b, 'DELETE', "/infant-adaptation-plans/{$id}")->assertNotFound();
    infAdaptCreate($b, $a['a'])->assertNotFound();
    expect(infAdaptList($b)->assertOk()->json('meta.total'))->toBe(0)
        ->and(Inf::send($a, 'GET', "/infant-adaptation-plans/{$id}")->json('notes'))->toBe('Nota ficticia');
});
