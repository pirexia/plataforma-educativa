<?php

use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AlumTestHelpers;
use Tests\Support\CursoTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a2), api.md §1.4 y §1.5, funcional.md §13.2.2 puntos 2 a 5 y 9, CA-INF-007, -008, -019, -101, RN-INF-06,
// -07, INV-001, INV-002, INV-003, INV-010, INV-011, INV-015: excepciones de ratio.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Grupo A con tramo, máximo 1 y la plaza ocupada por «Primero». */
function infExcWorld(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1);
    $s['first'] = Inf::enroll($s, $s['groupA'], 'Primero');

    return $s;
}

function infExcEnroll(array $s, ?string $group, string $name)
{
    $student = AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01']);

    return Inf::send($s, 'POST', '/enrollments', array_filter([
        'student' => $student['public_id'], 'academic_year' => $s['year']->public_id, 'course' => $s['course'], 'group' => $group, 'enrolled_on' => '2026-09-10',
    ], static fn ($value): bool => $value !== null));
}

/** @return array<string, mixed> la fila del grupo en el estado de ratio */
function infExcStatus(array $s, int $index = 0): array
{
    return Inf::send($s, 'GET', "/infant-ratio-status?academic_year={$s['year']->public_id}")->assertOk()->json("data.{$index}");
}

/** @return array<string, mixed> */
function infExcShow(array $s, string $id): array
{
    return Inf::send($s, 'GET', "/infant-ratio-exceptions/{$id}")->assertOk()->json();
}

function infExcConsumptions(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('infant_ratio_exceptions')->where('kind', 'consumo')->count());
}

function infExcApprove(array $s, string $enrollment, string $group, object $approver)
{
    $request = Inf::send($s, 'POST', '/group-change-requests', ['enrollment' => $enrollment, 'to_group' => $group, 'reason' => 'Motivo ficticio'])
        ->assertCreated()->json('public_id');

    $response = Inf::send($s, 'POST', "/group-change-requests/{$request}/approval", [], $approver);

    if (! $response->isOk()) {
        Inf::send($s, 'POST', "/group-change-requests/{$request}/cancellation")->assertOk();
    }

    return $response;
}

test('CA-INF-007: con una excepción concedida el grupo lleno admite una matrícula, que la consume; la siguiente es 409 con aforo 2', function (): void {
    $s = infExcWorld('inf-exc-grant');
    infExcEnroll($s, $s['groupA'], 'Antes')->assertStatus(409)->assertJsonPath('errors.group.0.params.capacity', 1);

    $grant = Inf::grant($s, $s['groupA'])->assertCreated();
    $id = $grant->json('public_id');
    expect($grant->headers->get('Location'))->toEndWith("/api/v1/infant-ratio-exceptions/{$id}")
        ->and($grant->json('state'))->toBe('vigente')
        ->and($grant->json('group.public_id'))->toBe($s['groupA'])
        ->and($grant->json('justification'))->toBe('Justificacion ficticia')
        ->and($grant->json('granted_by.public_id'))->toBe($s['admin']->public_id)
        ->and($grant->json('consumed_by_enrollment'))->toBeNull()
        ->and(infExcStatus($s))->toMatchArray(['open_exceptions' => 1, 'capacity' => 2, 'state' => 'con_plazas']);

    $second = infExcEnroll($s, $s['groupA'], 'Segundo')->assertCreated()->json('public_id');

    $consumed = infExcShow($s, $id);
    expect($consumed['state'])->toBe('consumida')
        ->and($consumed['consumed_by_enrollment'])->toBe(['public_id' => $second])
        ->and($consumed['consumed_at'])->not->toBeNull()
        ->and(infExcStatus($s))->toMatchArray(['open_exceptions' => 0, 'capacity' => 2, 'state' => 'completo']);

    infExcEnroll($s, $s['groupA'], 'Tercero')->assertStatus(409)->assertJsonPath('errors.group.0.params.capacity', 2);

    $response = Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'Motivo ficticio'])->assertStatus(409);
    expect($response->json('errors.conflict.0.code'))->toBe('inf.conflict.exception_not_open')
        ->and(infExcConsumptions($s))->toBe(1);
});

test('§13.2.2 punto 2: sin superar el máximo no se consume y la concesión sigue vigente', function (): void {
    $s = Inf::world('inf-exc-fits');
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 2);
    $id = Inf::grant($s, $s['groupA'])->assertCreated()->json('public_id');

    infExcEnroll($s, $s['groupA'], 'Uno')->assertCreated();
    infExcEnroll($s, $s['groupA'], 'Dos')->assertCreated();

    expect(infExcShow($s, $id)['state'])->toBe('vigente')->and(infExcStatus($s))->toMatchArray(['capacity' => 3, 'open_exceptions' => 1]);

    infExcEnroll($s, $s['groupA'], 'Tres')->assertCreated();
    expect(infExcShow($s, $id)['state'])->toBe('consumida');
});

test('CA-INF-019 OPEN-INF-32: la excepción consumida suma mientras su matrícula ocupa plaza, también con la baja a futuro; después deja de sumar', function (): void {
    $s = infExcWorld('inf-exc-places');
    $first = Inf::grant($s, $s['groupA'])->json('public_id');
    Inf::grant($s, $s['groupA'])->assertCreated();

    $second = infExcEnroll($s, $s['groupA'], 'Segundo')->assertCreated()->json('public_id');
    $third = infExcEnroll($s, $s['groupA'], 'Tercero')->assertCreated()->json('public_id');
    infExcEnroll($s, $s['groupA'], 'Cuarto')->assertStatus(409)->assertJsonPath('errors.group.0.params.capacity', 3);
    // La concesión más antigua se consume primero.
    expect(infExcShow($s, $first)['consumed_by_enrollment'])->toBe(['public_id' => $second]);

    Inf::send($s, 'POST', "/enrollments/{$second}/withdrawal", ['withdrawn_on' => now()->addDays(20)->toDateString(), 'withdrawal_reason' => 'traslado'])->assertOk();
    expect(infExcStatus($s))->toMatchArray(['capacity' => 3, 'total_active_enrollments' => 3, 'state' => 'completo']);

    Inf::send($s, 'POST', "/enrollments/{$third}/withdrawal", ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => 'traslado'])->assertOk();
    expect(infExcStatus($s))->toMatchArray(['capacity' => 2, 'total_active_enrollments' => 2, 'state' => 'completo']);
    infExcEnroll($s, $s['groupA'], 'Quinto')->assertStatus(409)->assertJsonPath('errors.group.0.params.capacity', 2);
});

test('CA-INF-019 §13.2.2 puntos 2 y 4: asignación y cambio de grupo consumen; al salir deja de sumar y al volver sin plaza hace falta otra concesión, que no suma doble', function (): void {
    $s = infExcWorld('inf-exc-move');
    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['matricula.aprobar', 'matricula.leer']);
    Inf::grant($s, $s['groupA'])->assertCreated();
    Inf::grant($s, $s['groupA'])->assertCreated();

    $loose = infExcEnroll($s, null, 'SinGrupo')->assertCreated()->json('public_id');
    Inf::send($s, 'PATCH', "/enrollments/{$loose}", ['group' => $s['groupA']])->assertOk();
    $moving = infExcEnroll($s, $s['groupB'], 'EnB')->assertCreated()->json('public_id');
    infExcApprove($s, $moving, $s['groupA'], $approver)->assertOk();
    expect(infExcConsumptions($s))->toBe(2)->and(infExcStatus($s))->toMatchArray(['capacity' => 3, 'total_active_enrollments' => 3]);

    infExcApprove($s, $moving, $s['groupB'], $approver)->assertOk();
    expect(infExcStatus($s))->toMatchArray(['capacity' => 2, 'total_active_enrollments' => 2]);
    infExcEnroll($s, $s['groupA'], 'Otro')->assertStatus(409);
    infExcApprove($s, $moving, $s['groupA'], $approver)->assertStatus(409)->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded');

    Inf::grant($s, $s['groupA'])->assertCreated();
    infExcApprove($s, $moving, $s['groupA'], $approver)->assertOk();
    expect(infExcConsumptions($s))->toBe(3)->and(infExcStatus($s))->toMatchArray(['capacity' => 3, 'total_active_enrollments' => 3, 'state' => 'completo']);
});

test('CA-INF-101: anular una matrícula que consumió una excepción es 409 infant_ratio_exception, también tras cambiar de grupo; la baja es 200', function (): void {
    $s = infExcWorld('inf-exc-annul');
    Inf::grant($s, $s['groupA'])->assertCreated();
    $second = infExcEnroll($s, $s['groupA'], 'Segundo')->assertCreated()->json('public_id');

    $response = Inf::send($s, 'DELETE', "/enrollments/{$second}")->assertStatus(409);
    expect($response->json('errors.dependents.0.code'))->toBe('alum.conflict.has_dependents')
        ->and($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_ratio_exception'])
        ->and($response->json('errors.dependents.0.message'))->toContain('excepción de ratio de Infantil');

    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['matricula.aprobar', 'matricula.leer']);
    infExcApprove($s, $second, $s['groupB'], $approver)->assertOk();
    Inf::send($s, 'DELETE', "/enrollments/{$second}")->assertStatus(409);
    Inf::send($s, 'POST', "/enrollments/{$second}/withdrawal", ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => 'traslado'])->assertOk();

    // Sin consumo se anula como siempre.
    Inf::send($s, 'DELETE', "/enrollments/{$s['first']}")->assertNoContent();
});

test('CA-INF-008 RN-INF-07: la justificación es obligatoria y el grupo debe tener tramo; una anulada no suma y no se anula dos veces', function (): void {
    $s = infExcWorld('inf-exc-rules');
    $code = fn ($response, string $field): string => Scales::errorCode($response->assertStatus(422), $field);

    expect($code(Inf::grant($s, $s['groupA'], justification: null), 'justification'))->toBe('inf.validation.justification_required')
        ->and($code(Inf::grant($s, $s['groupA'], justification: "  \n "), 'justification'))->toBe('inf.validation.justification_required')
        ->and($code(Inf::grant($s, $s['groupA'], justification: str_repeat('ñ', 1001)), 'justification'))->toBe('inf.validation.text_too_long')
        ->and($code(Inf::grant($s, $s['groupB']), 'group'))->toBe('inf.validation.group_not_banded')
        ->and($code(Inf::grant($s, (string) Str::ulid()), 'group'))->toBe('inf.validation.group_not_found');

    $id = Inf::grant($s, $s['groupA'], justification: str_repeat('ñ', 1000))->assertCreated()->json('public_id');
    expect($code(Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => ' ']), 'reason'))->toBe('inf.validation.justification_required');

    $cancelled = Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'Motivo ficticio'])->assertOk();
    expect($cancelled->json('state'))->toBe('anulada')
        ->and($cancelled->json('cancellation_reason'))->toBe('Motivo ficticio')
        ->and($cancelled->json('cancelled_by.public_id'))->toBe($s['admin']->public_id)
        ->and($cancelled->json('cancelled_at'))->not->toBeNull()
        ->and(infExcStatus($s))->toMatchArray(['open_exceptions' => 0, 'capacity' => 1]);
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'Otra vez'])->assertStatus(409);
    infExcEnroll($s, $s['groupA'], 'Segundo')->assertStatus(409);

    foreach (['PATCH', 'DELETE', 'PUT'] as $method) {
        Inf::send($s, $method, "/infant-ratio-exceptions/{$id}")->assertStatus(405);
    }
});

test('INV-011 api.md §1.5: la concesión exige Idempotency-Key, repetirla no crea otra y la respuesta no se guarda entera', function (): void {
    $s = infExcWorld('inf-exc-idem');
    $key = (string) Str::ulid();

    Inf::send($s, 'POST', '/infant-ratio-exceptions', ['group' => $s['groupA'], 'justification' => 'x'])->assertStatus(400);
    $id = Inf::grant($s, $s['groupA'], key: $key)->assertCreated()->json('public_id');
    $replay = Inf::grant($s, $s['groupA'], key: $key)->assertCreated();

    expect($replay->json('public_id'))->toBe($id)
        ->and($replay->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and(Inf::send($s, 'GET', "/infant-ratio-exceptions?academic_year={$s['year']->public_id}")->assertOk()->json('meta.total'))->toBe(1);

    $stored = app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('idempotency_keys')->where('idempotency_key', $key)->value('response_body'));
    expect(json_decode((string) $stored, true))->toBe(['public_id' => $id]);
});

test('api.md §1.5: el listado pagina y filtra por estado y grupo, la más reciente primero', function (): void {
    $s = infExcWorld('inf-exc-list');
    Inf::band($s, $s['groupB'], '0-1');
    $consumed = Inf::grant($s, $s['groupA'])->json('public_id');
    infExcEnroll($s, $s['groupA'], 'Segundo')->assertCreated();
    $open = Inf::grant($s, $s['groupA'])->json('public_id');
    $cancelled = Inf::grant($s, $s['groupB'])->json('public_id');
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$cancelled}/cancellation", ['reason' => 'x'])->assertOk();
    $base = "/infant-ratio-exceptions?academic_year={$s['year']->public_id}";
    $ids = fn (string $query): array => array_column(Inf::send($s, 'GET', $base.$query)->assertOk()->json('data'), 'public_id');

    expect($ids(''))->toBe([$cancelled, $open, $consumed])
        ->and($ids('&state=vigente'))->toBe([$open])
        ->and($ids('&state=consumida'))->toBe([$consumed])
        ->and($ids('&state=anulada'))->toBe([$cancelled])
        ->and($ids("&group={$s['groupB']}"))->toBe([$cancelled])
        ->and($ids('&group='.Str::ulid()))->toBe([])
        ->and($ids('&per_page=1&page=2'))->toBe([$open]);

    expect(Scales::errorCode(Inf::send($s, 'GET', $base.'&state=otro')->assertStatus(422), 'state'))->toBe('inf.validation.state_invalid');
    Inf::send($s, 'GET', '/infant-ratio-exceptions')->assertStatus(422);
});

test('CA-INF-008 INV-002: sin sesión 401; sin permiso 403; leer no concede ni anula', function (): void {
    $s = infExcWorld('inf-exc-perms');
    $id = Inf::grant($s, $s['groupA'])->json('public_id');
    $none = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'nada', ['estructura_academica.leer']);
    $writer = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'escribe', ['ciclo_infantil.leer', 'ciclo_infantil.actualizar']);
    $list = "/infant-ratio-exceptions?academic_year={$s['year']->public_id}";

    foreach ([['GET', $list], ['GET', "/infant-ratio-exceptions/{$id}"], ['POST', '/infant-ratio-exceptions'], ['POST', "/infant-ratio-exceptions/{$id}/cancellation"]] as [$method, $path]) {
        resetSessionState();
        test()->json($method, coreApiUrl($s['tenant']->slug, $path))->assertUnauthorized();
        Inf::send($s, $method, $path, [], $none)->assertForbidden();
    }

    Inf::send($s, 'GET', $list, [], $writer)->assertOk();
    Inf::send($s, 'GET', "/infant-ratio-exceptions/{$id}", [], $writer)->assertOk();
    Inf::grant($s, $s['groupA'], $writer)->assertForbidden();
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'x'], $writer)->assertForbidden();
});

test('CA-INF-070 INV-001: el centro B no lee, lista, anula ni concede sobre lo del centro A, y sus excepciones no suman', function (): void {
    $a = infExcWorld('inf-exc-iso-a');
    $id = Inf::grant($a, $a['groupA'])->json('public_id');
    $b = infExcWorld('inf-exc-iso-b');

    Inf::send($b, 'GET', "/infant-ratio-exceptions/{$id}")->assertNotFound();
    Inf::send($b, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'x'])->assertNotFound();
    Inf::send($b, 'GET', "/infant-ratio-exceptions?academic_year={$a['year']->public_id}")->assertNotFound();
    Inf::send($b, 'GET', "/infant-ratio-exceptions?academic_year={$b['year']->public_id}")->assertOk()->assertJsonCount(0, 'data');
    expect(Scales::errorCode(Inf::grant($b, $a['groupA'])->assertStatus(422), 'group'))->toBe('inf.validation.group_not_found');
    infExcEnroll($b, $b['groupA'], 'Segundo')->assertStatus(409);

    expect(infExcShow($a, $id)['state'])->toBe('vigente');
});

test('CA-INF-071 RN-CURSO-33: curso cerrado sin curso_historico.leer es 404; con él se lee y escribir es 409', function (): void {
    $s = infExcWorld('inf-exc-closed');
    $id = Inf::grant($s, $s['groupA'])->json('public_id');
    $reader = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'lector', ['ciclo_infantil.leer', 'ciclo_infantil.aprobar']);
    resetSessionState();
    test()->actingAs($s['admin']);
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);

    Inf::send($s, 'GET', "/infant-ratio-exceptions?academic_year={$s['year']->public_id}", [], $reader)->assertNotFound();
    Inf::send($s, 'GET', "/infant-ratio-exceptions/{$id}", [], $reader)->assertNotFound();
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'x'], $reader)->assertNotFound();
    expect(infExcShow($s, $id)['state'])->toBe('vigente');
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$id}/cancellation", ['reason' => 'x'])->assertStatus(409)
        ->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    Inf::grant($s, $s['groupA'])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
});

test('CA-INF-074 §13.2.2 punto 9 INV-003: conceder, consumir y anular dejan auditoría sin justificación ni matrícula', function (): void {
    $s = infExcWorld('inf-exc-audit');
    Inf::grant($s, $s['groupA'], justification: 'Texto reservado uno')->assertCreated();
    infExcEnroll($s, $s['groupA'], 'Segundo')->assertCreated();
    $other = Inf::grant($s, $s['groupA'], justification: 'Texto reservado dos')->json('public_id');
    Inf::send($s, 'POST', "/infant-ratio-exceptions/{$other}/cancellation", ['reason' => 'Texto reservado tres'])->assertOk();

    $rows = Scales::audit($s['tenant'], 'infant_ratio_exception', 'created');

    // Dos concesiones, un consumo y una anulación.
    expect($rows)->toHaveCount(4)
        ->and(json_encode($rows->map->getAttributes()->all()))->not->toContain('Texto reservado');

    foreach ($rows as $row) {
        $changes = json_decode((string) $row->getRawOriginal('changes'), true);

        foreach (['justification', 'enrollment_id'] as $attribute) {
            // De la justificación y la matrícula solo queda que cambiaron, nunca su valor.
            expect(isset($changes[$attribute]['to']))->toBeFalse($attribute);
        }
    }
});

test('§13.2.2 punto 8 OPEN-INF-35: authorization_state es la mejor de las iniciadas, no_iniciada si todas son futuras y null sin ninguna', function (): void {
    $s = infExcWorld('inf-exc-auth');
    $day = fn (int $days): string => now('Europe/Madrid')->addDays($days)->toDateString();
    $add = fn (int $from, ?int $until) => Inf::send($s, 'POST', '/infant-cycle-authorizations', array_filter([
        'reference' => 'EXP-FICTICIO', 'issuing_body' => 'Organismo ficticio', 'valid_from' => $day($from), 'valid_until' => $until === null ? null : $day($until),
    ], static fn ($v): bool => $v !== null))->assertCreated();
    $state = fn (string $query = ''): ?string => Inf::send($s, 'GET', "/infant-ratio-status?academic_year={$s['year']->public_id}{$query}")->assertOk()->json('data.0.authorization_state');

    expect($state())->toBeNull();
    $add(5, 100);
    expect($state())->toBe('no_iniciada');
    $add(-100, -1);
    expect($state())->toBe('caducada');
    infExcEnroll($s, $s['groupB'], 'Caducada')->assertCreated();
    $add(-100, 30);
    expect($state())->toBe('proxima_a_caducar');
    $add(-100, null);
    // La fecha pedida no le afecta.
    expect($state())->toBe('vigente')->and($state('&date='.$day(-200)))->toBe('vigente');
});
