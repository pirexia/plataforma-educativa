<?php

use App\Modules\Acad\Domain\Models\TeachingAssignment;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2 T2), asistencia.md §3.2 §6, RN-ACAD-160 a -176, CA-ACAD-162 a -169, ADR-038, ADR-044 §4.2, INV-010,
// INV-015: endpoints 2 a 6 (listado, detalle, alta, corrección y anulación de pases de lista).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Lunes del curso de prueba y martes siguiente (`sessionP` es lunes y `sessionQ` martes). */
const ROLL_MONDAY = '2026-11-02';
const ROLL_TUESDAY = '2026-11-03';

/**
 * Centro de prueba con P (clase, MAT en 2A), Q (clase, LEN en 2A), R (clase, MAT en 2B), la tutora T de 2A (grupo), jefatura
 * (todos) y un usuario sin asignación.
 *
 * @return array<string, mixed>
 */
function rollWorld(string $slug): array
{
    $s = Att::world($slug);
    $all = ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar'];
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', array_fill_keys($all, 'grupo'));
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', $all);
    $s['users']['ajeno'] = Api::userWithScopes($s['tenant'], $s['admin'], 'ajeno', array_fill_keys($all, 'grupo'));
    $s['users']['sin'] = Api::userWithScopes($s['tenant'], $s['admin'], 'sinasignacion', ['asistencia.leer' => 'clase', 'asistencia.crear' => 'clase']);

    return $s;
}

/** Alta del pase de sesión de P (lunes, MAT en 2A) con las marcas dadas. */
function rollPost(array $s, string $who, array $marks = [], string $date = ROLL_MONDAY, ?string $session = 'sessionP', array $overrides = [])
{
    return Att::send($s, $s['users'][$who] ?? $s['admin'], 'POST', '/attendance-rolls', Att::body($s, $date, $marks, $session, $overrides));
}

function rollEnrollment(array $s, int $position): string
{
    return Att::publicOf($s, 'enrollments', $s['enrollments'][$position]);
}

test('CA-ACAD-162 RN-ACAD-166 RN-ACAD-169: P pasa lista de su sesión con una falta y un retraso; solo se guardan las excepciones y la lista queda guardada', function (): void {
    $s = rollWorld('rl-162');

    $r = rollPost($s, 'p', [0 => 'falta', 1 => 'retraso'])->assertCreated();

    expect($r->json('kind'))->toBe('sesion')
        ->and($r->json('version'))->toBe(1)
        ->and($r->json('subject.code'))->toBe('MAT')
        ->and($r->json('taken_by.public_id'))->toBe($s['users']['p']->public_id)
        ->and($r->json('marks'))->toHaveCount(2)
        ->and(array_column($r->json('marks'), 'type'))->toBe(['falta', 'retraso'])
        ->and($r->json('marks.0.name'))->toBe('Alumno Uno')
        ->and($r->json('roster'))->toHaveCount(2)
        ->and($r->headers->get('Location'))->toContain('/api/v1/attendance-rolls/'.$r->json('public_id'));

    $row = Att::inTenant($s, fn () => AttendanceRoll::query()->where('public_id', $r->json('public_id'))->first());
    expect($row->roster_size)->toBe(2)
        ->and($row->roster_enrollment_ids)->toBe([$s['enrollments'][0], $s['enrollments'][1]])
        ->and(Att::inTenant($s, fn () => AttendanceMark::query()->count()))->toBe(2)
        ->and(Att::auditCount($s, 'attendance_roll', 'created'))->toBe(1)
        ->and(Att::auditCount($s, 'attendance_mark', 'created'))->toBe(2);

    // Todos presentes: `marks: []` ⇒ 201 y cero marcas.
    $none = rollPost($s, 'p', [], '2026-11-09')->assertCreated();
    expect($none->json('marks'))->toBe([]);
});

test('CA-ACAD-163 RN-ACAD-169 INV-011: repetir con la misma Idempotency-Key devuelve lo original; con otra clave, 409 roll_exists; sin clave, 400', function (): void {
    $s = rollWorld('rl-163');
    $body = Att::body($s, ROLL_MONDAY, [0 => 'falta'], 'sessionP');
    $key = (string) Str::ulid();

    $first = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, $key)->assertCreated();
    $again = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, $key)->assertCreated();
    $other = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body)->assertStatus(409);

    expect($again->json('public_id'))->toBe($first->json('public_id'))
        ->and($again->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and(Att::inTenant($s, fn () => AttendanceRoll::query()->count()))->toBe(1)
        ->and($other->json('errors.roll.0.code'))->toBe('asistencia.conflict.roll_exists')
        ->and($other->json('errors.roll.0.params.roll'))->toBe($first->json('public_id'))
        ->and($other->json('errors.roll.0.params.version'))->toBe(1);

    Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, false)->assertStatus(400);
});

test('CA-ACAD-164 RN-ACAD-163: un pase diario y uno de sesión del mismo grupo y día no conviven; anulado el diario, el de sesión entra', function (): void {
    $s = rollWorld('rl-164');

    $daily = Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY))->assertCreated();
    rollPost($s, 'p')->assertStatus(422)->assertJsonPath('errors.timetable_session.0.code', 'asistencia.validation.roll_kind_conflict');
    expect(Att::inTenant($s, fn () => AttendanceRoll::query()->count()))->toBe(1);

    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-rolls/{$daily->json('public_id')}")->assertNoContent();
    rollPost($s, 'p')->assertCreated();
    // Y al revés: ahora el diario es el que choca.
    Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY))->assertStatus(422)->assertJsonPath('errors.timetable_session.0.code', 'asistencia.validation.roll_kind_conflict');
});

test('CA-ACAD-165 RN-ACAD-160 RN-ACAD-164 RN-ACAD-165: fecha futura, fuera del curso, sesión de otro día o grupo y academic_year en el cuerpo', function (): void {
    $s = rollWorld('rl-165');
    $tomorrow = now()->addDays(2)->toDateString();

    // Fecha futura (el diario, con la tutora, para no depender del día de la semana).
    Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, $tomorrow))->assertStatus(422)->assertJsonPath('errors.date.0.code', 'asistencia.validation.roll_date_in_future');
    Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, '2026-08-03'))->assertStatus(422)->assertJsonPath('errors.date.0.code', 'asistencia.validation.roll_outside_academic_year');
    // Sesión de los lunes con fecha de martes.
    rollPost($s, 'p', [], ROLL_TUESDAY)->assertStatus(422)->assertJsonPath('errors.timetable_session.0.code', 'asistencia.validation.session_not_on_date');
    // Sesión de 2B (R) con el grupo 2A, con ámbito `todos`.
    Att::send($s, $s['users']['todos'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY, [], 'sessionR'))->assertStatus(422)->assertJsonPath('errors.timetable_session.0.code', 'asistencia.validation.session_not_on_date');
    // Sesión inexistente (ámbito `todos`).
    Att::send($s, $s['users']['todos'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY, [], null, ['timetable_session' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']))->assertStatus(422)->assertJsonPath('errors.timetable_session.0.code', 'asistencia.validation.parent_not_found');
    // `academic_year` en el cuerpo.
    rollPost($s, 'p', [], ROLL_MONDAY, 'sessionP', ['academic_year' => $s['year']->public_id])->assertStatus(422)->assertJsonPath('errors.academic_year.0.code', 'asistencia.validation.academic_year_not_allowed');
    // Una fecha pasada dentro del curso sí.
    rollPost($s, 'p', [], '2026-10-26')->assertCreated();
    expect(Att::inTenant($s, fn () => AttendanceRoll::query()->count()))->toBe(1)
        ->and(Att::auditCount($s, 'attendance_roll', 'created'))->toBe(1);
});

test('CA-ACAD-166 RN-ACAD-167 RN-ACAD-168: marcas de otra lista, de tipo inválido o repetidas se rechazan y no escriben nada', function (): void {
    $s = rollWorld('rl-166');
    $e2B = rollEnrollment($s, 2);
    $good = rollEnrollment($s, 0);

    $reject = function (array $marks, string $code) use ($s): void {
        rollPost($s, 'p', [], ROLL_MONDAY, 'sessionP', ['marks' => $marks])->assertStatus(422)->assertJsonPath('errors.marks.0.code', "asistencia.validation.{$code}");
    };

    $reject([['enrollment' => $e2B, 'type' => 'falta']], 'enrollment_not_in_roll_group');
    $reject([['enrollment' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'type' => 'falta']], 'enrollment_not_in_roll_group');
    $reject([['enrollment' => $good, 'type' => 'ausente']], 'mark_type_invalid');
    $reject([['enrollment' => $good, 'type' => 'falta'], ['enrollment' => $good, 'type' => 'retraso']], 'marks_duplicated');
    $reject(array_fill(0, 201, ['enrollment' => $good, 'type' => 'falta']), 'marks_too_many');

    // Una matrícula dada de baja antes de la fecha no está en la lista guardada del pase nuevo.
    Att::as($s, fn () => app(EnrollmentService::class)->withdraw($s['admin'], $good, ['withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado']));
    $reject([['enrollment' => $good, 'type' => 'falta']], 'enrollment_not_in_roll_group');

    expect(Att::inTenant($s, fn () => [AttendanceRoll::query()->count(), AttendanceMark::query()->count()]))->toBe([0, 0])
        ->and(Att::auditCount($s, 'attendance_roll'))->toBe(0);
});

test('CA-ACAD-167 RN-ACAD-170: el PUT por conjunto actualiza lo que cambia, crea lo nuevo, da de baja lo ausente y no hace nada si no hay cambios', function (): void {
    $s = rollWorld('rl-167');
    $created = rollPost($s, 'p', [0 => 'falta', 1 => 'retraso'])->assertCreated();
    $id = $created->json('public_id');
    $e0 = rollEnrollment($s, 0);
    $e1 = rollEnrollment($s, 1);

    // Conserva la falta de 0, cambia el retraso de 1 a falta: 200, versión 2, una `updated` del pase y una de la marca.
    $put = Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [['enrollment' => $e0, 'type' => 'falta'], ['enrollment' => $e1, 'type' => 'falta']]])->assertOk();
    expect($put->json('version'))->toBe(2)
        ->and(array_column($put->json('marks'), 'type'))->toBe(['falta', 'falta'])
        ->and(Att::auditCount($s, 'attendance_roll', 'updated'))->toBe(1)
        ->and(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(1);

    // El mismo conjunto otra vez: sigue la versión 2 y no hay entradas nuevas.
    $same = Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 2, 'marks' => [['enrollment' => $e0, 'type' => 'falta'], ['enrollment' => $e1, 'type' => 'falta']]])->assertOk();
    expect($same->json('version'))->toBe(2)
        ->and(Att::auditCount($s, 'attendance_roll', 'updated'))->toBe(1)
        ->and(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(1);

    // Quitar una marca: `deleted` en ella; añadir la ausente después crea otra.
    $drop = Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 2, 'marks' => [['enrollment' => $e0, 'type' => 'falta']]])->assertOk();
    expect($drop->json('version'))->toBe(3)
        ->and($drop->json('marks'))->toHaveCount(1)
        ->and(Att::auditCount($s, 'attendance_mark', 'deleted'))->toBe(1)
        ->and(Att::inTenant($s, fn () => AttendanceMark::query()->count()))->toBe(1)
        ->and(Att::inTenant($s, fn () => AttendanceMark::withTrashed()->count()))->toBe(2);
});

test('CA-ACAD-168 RN-ACAD-170: un PUT con versión desfasada es 409 roll_version_conflict con el estado actual y no cambia nada; sin version, 422', function (): void {
    $s = rollWorld('rl-168');
    $id = rollPost($s, 'p', [0 => 'falta'])->assertCreated()->json('public_id');
    $e1 = rollEnrollment($s, 1);
    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [['enrollment' => rollEnrollment($s, 0), 'type' => 'falta'], ['enrollment' => $e1, 'type' => 'retraso']]])->assertOk();

    $conflict = Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => []])->assertStatus(409);

    expect($conflict->json('errors.version.0.code'))->toBe('asistencia.conflict.roll_version_conflict')
        ->and($conflict->json('errors.version.0.params.version'))->toBe(2)
        ->and($conflict->json('errors.version.0.params.marks'))->toHaveCount(2)
        ->and($conflict->json('errors.version.0.params.updated_by.public_id'))->toBe($s['users']['p']->public_id)
        ->and($conflict->json('errors.version.0.params.updated_at'))->not->toBeNull()
        ->and(Att::inTenant($s, fn () => AttendanceMark::query()->count()))->toBe(2);

    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['marks' => []])->assertStatus(422)->assertJsonPath('errors.version.0.code', 'asistencia.validation.required');
});

test('CA-ACAD-169 RN-ACAD-161 RN-ACAD-172 RN-ACAD-173: grupo, fecha o sesión en el PUT es parent_immutable; recorded_at futuro es inválido; DELETE anula pase y marcas y libera la clave', function (): void {
    $s = rollWorld('rl-169');
    $id = rollPost($s, 'p', [0 => 'falta'])->assertCreated()->json('public_id');

    foreach (['group' => 'x', 'date' => ROLL_TUESDAY, 'timetable_session' => 'x'] as $key => $value) {
        Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [], $key => $value])->assertStatus(422)->assertJsonPath("errors.{$key}.0.code", 'asistencia.validation.parent_immutable');
    }

    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [], 'recorded_at' => now()->addHour()->toIso8601String()])->assertStatus(422)->assertJsonPath('errors.recorded_at.0.code', 'asistencia.validation.recorded_at_invalid');
    rollPost($s, 'todos', [], '2026-11-09', 'sessionP', ['recorded_at' => '2026-11-01T10:00:00Z'])->assertStatus(422)->assertJsonPath('errors.recorded_at.0.code', 'asistencia.validation.recorded_at_invalid');
    $ok = rollPost($s, 'todos', [], '2026-11-09', 'sessionP', ['recorded_at' => '2026-11-09T09:00:00+01:00'])->assertCreated();
    expect($ok->json('recorded_at'))->not->toBeNull();

    // Con sesión de P, la tutora (grupo) anula el de la fecha 2026-11-02.
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-rolls/{$id}")->assertNoContent();
    expect(Att::inTenant($s, fn () => [AttendanceRoll::query()->where('public_id', $id)->count(), AttendanceMark::query()->count()]))->toBe([0, 0])
        ->and(Att::auditCount($s, 'attendance_roll', 'deleted'))->toBe(1)
        ->and(Att::auditCount($s, 'attendance_mark', 'deleted'))->toBe(1);
    rollPost($s, 'p', [0 => 'falta'])->assertCreated();
});

test('RN-ACAD-171 RN-ACAD-173: una marca justificada no se quita ni cambia de tipo y su pase no se anula', function (): void {
    $s = rollWorld('rl-171');
    $id = rollPost($s, 'p', [0 => 'falta'])->assertCreated()->json('public_id');
    Att::inTenant($s, fn () => AttendanceMark::query()->firstOrFail()->forceFill(['justified_at' => now(), 'justified_by' => $s['admin']->id])->save());
    $e0 = rollEnrollment($s, 0);

    $removed = Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => []])->assertStatus(422);
    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [['enrollment' => $e0, 'type' => 'retraso']]])->assertStatus(422)->assertJsonPath('errors.marks.0.code', 'asistencia.validation.mark_justified');
    expect($removed->json('errors.marks.0.params.enrollments'))->toBe([$e0]);

    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-rolls/{$id}")->assertStatus(409)->assertJsonPath('errors.dependents.0.code', 'asistencia.conflict.has_dependents');
    // Conservarla y no tocar nada es válido.
    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$id}", ['version' => 1, 'marks' => [['enrollment' => $e0, 'type' => 'falta']]])->assertOk()->assertJsonPath('version', 1);
});

test('CA-ACAD-171 RN-ACAD-180 ADR-044 §4.2: listado y detalle acotados por ámbito; lo no alcanzado es 404 como lo inexistente', function (): void {
    $s = rollWorld('rl-171b');
    $mat = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY, [], 'sessionP'))->assertCreated()->json('public_id');
    $len = Att::send($s, $s['users']['q'], 'POST', '/attendance-rolls', Att::body($s, ROLL_TUESDAY, [], 'sessionQ'))->assertCreated()->json('public_id');
    $daily = Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04'))->assertCreated()->json('public_id');
    $b = Att::send($s, $s['users']['r'], 'POST', '/attendance-rolls', Att::body($s, ROLL_MONDAY, [], 'sessionR', [], 'groupB'))->assertCreated()->json('public_id');
    $year = $s['year']->public_id;
    $list = fn (string $who) => array_column(Att::send($s, $s['users'][$who], 'GET', "/attendance-rolls?academic_year={$year}")->assertOk()->json('data'), 'public_id');

    expect($list('p'))->toBe([$mat])
        ->and($list('q'))->toBe([$len])
        ->and($list('r'))->toBe([$b])
        ->and($list('t'))->toEqualCanonicalizing([$mat, $len, $daily])
        ->and($list('todos'))->toEqualCanonicalizing([$mat, $len, $daily, $b])
        ->and($list('sin'))->toBe([]);

    foreach ([$len, $daily, $b, '01ARZ3NDEKTSV4RRFFQ69G5FAV'] as $hidden) {
        $r = Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$hidden}")->assertNotFound();
        expect($r->json('type'))->toBe('urn:pge:error:not-found');
    }

    Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$mat}")->assertOk()->assertJsonPath('public_id', $mat);
    Att::send($s, $s['users']['t'], 'GET', "/attendance-rolls/{$b}")->assertNotFound();
    // `academic_year` es obligatorio; uno inexistente es 404.
    Att::send($s, $s['users']['p'], 'GET', '/attendance-rolls')->assertStatus(422);
    Att::send($s, $s['users']['p'], 'GET', '/attendance-rolls?academic_year=01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertNotFound();
    // Filtros: por fecha y por grupo.
    expect(array_column(Att::send($s, $s['users']['todos'], 'GET', "/attendance-rolls?academic_year={$year}&from=2026-11-03&to=2026-11-03")->json('data'), 'public_id'))->toBe([$len]);
});

test('CA-ACAD-172 RN-ACAD-181: el alta fuera de ámbito es 404 sin fila ni auditoría; en ámbito, 201; corregir y anular fuera de ámbito, 404', function (): void {
    $s = rollWorld('rl-172');
    $before = fn (): array => Att::inTenant($s, fn () => [AttendanceRoll::withTrashed()->count(), AttendanceMark::withTrashed()->count()]);

    // P: su sesión sí; la de Q, un diario de 2A y uno de 2B, no.
    rollPost($s, 'p')->assertCreated();
    $attempts = [
        ['p', Att::body($s, ROLL_TUESDAY, [], 'sessionQ')],
        ['p', Att::body($s, '2026-11-04')],
        ['p', Att::body($s, ROLL_MONDAY, [], 'sessionR', [], 'groupB')],
        ['p', Att::body($s, ROLL_MONDAY, [0 => 'falta'], 'sessionR', [], 'groupB')],
        ['t', Att::body($s, ROLL_MONDAY, [], 'sessionR', [], 'groupB')],
        ['sin', Att::body($s, ROLL_MONDAY, [], 'sessionP')],
    ];
    $rolls = $before();
    $audit = Att::auditCount($s, 'attendance_roll');

    foreach ($attempts as [$who, $body]) {
        Att::send($s, $s['users'][$who], 'POST', '/attendance-rolls', $body)->assertNotFound();
    }

    expect($before())->toBe($rolls)->and(Att::auditCount($s, 'attendance_roll'))->toBe($audit);

    // T (grupo) hace el diario de 2A y no el de 2B.
    Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04'))->assertCreated();

    // PUT y DELETE de un pase fuera de ámbito.
    $q = Att::send($s, $s['users']['q'], 'POST', '/attendance-rolls', Att::body($s, ROLL_TUESDAY, [], 'sessionQ'))->assertCreated()->json('public_id');
    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$q}", ['version' => 1, 'marks' => []])->assertNotFound();
    Att::send($s, $s['users']['ajeno'], 'PUT', "/attendance-rolls/{$q}", ['version' => 1, 'marks' => []])->assertNotFound();
    Att::send($s, $s['users']['ajeno'], 'DELETE', "/attendance-rolls/{$q}")->assertNotFound();
});

test('RN-ACAD-181 (C2, C5): el 409 roll_exists solo con ámbito; fuera de ámbito el alta de un pase existente es el mismo 404', function (): void {
    $s = rollWorld('rl-c5');
    rollPost($s, 'q', [], ROLL_TUESDAY, 'sessionQ')->assertCreated();

    // Q repite su pase: 409. P intenta el de Q: 404 (no es oráculo de existencia).
    rollPost($s, 'q', [], ROLL_TUESDAY, 'sessionQ')->assertStatus(409);
    rollPost($s, 'p', [], ROLL_TUESDAY, 'sessionQ')->assertNotFound();
});

test('RN-ACAD-181 CA-ACAD-172 (C5): grupo inexistente, de otro centro, pase existente fuera de ámbito y alta fuera de ámbito dan la misma respuesta (cuerpo y cabeceras)', function (): void {
    $s = rollWorld('rl-ident');
    $other = Att::world('rl-ident-b');
    $foreignGroup = Att::publicOf($other, 'groups', $other['ids']['groupA']);
    Att::send($s, $s['users']['q'], 'POST', '/attendance-rolls', Att::body($s, ROLL_TUESDAY, [], 'sessionQ'))->assertCreated();

    $shape = function ($r): array {
        $body = $r->json();
        unset($body['request_id']);
        $headers = $r->headers->all();
        unset($headers['date'], $headers['x-request-id'], $headers['set-cookie'], $headers['cache-control']);

        return [$r->status(), $body, $headers];
    };

    $bodies = [
        'inexistente' => Att::body($s, ROLL_MONDAY, [], null, ['group' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']),
        'otro centro' => Att::body($s, ROLL_MONDAY, [], null, ['group' => $foreignGroup]),
        'existente fuera de ámbito' => Att::body($s, ROLL_TUESDAY, [], 'sessionQ'),
        'alta fuera de ámbito' => Att::body($s, '2026-11-04'),
    ];
    $results = array_map(fn (array $b): array => $shape(Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $b)), $bodies);

    expect($results['inexistente'][0])->toBe(404);

    foreach ($results as $name => $result) {
        expect($result)->toEqual($results['inexistente'], $name);
    }
});

test('RN-ACAD-181 (C3): un alta rechazada no encola ni emite nada fuera de la base de datos', function (): void {
    $s = rollWorld('rl-c3');
    Queue::fake();
    Mail::fake();
    Notification::fake();
    Bus::fake();

    rollPost($s, 'p', [], ROLL_TUESDAY, 'sessionQ')->assertNotFound();
    rollPost($s, 'p', [0 => 'falta'], ROLL_MONDAY, 'sessionP', ['marks' => [['enrollment' => rollEnrollment($s, 0), 'type' => 'xx']]])->assertStatus(422);
    rollPost($s, 'p', [0 => 'falta'])->assertCreated();

    Queue::assertNothingPushed();
    Bus::assertNothingDispatched();
    Mail::assertNothingSent();
    Notification::assertNothingSent();

    // Y el código del servicio no encola ni emite por sí mismo.
    $source = file_get_contents(app_path('Modules/Asistencia/Application/AttendanceRollService.php'));
    expect($source)->not->toMatch('/::dispatch\(|dispatch\(|event\(|Event::|Queue::|Mail::|Http::/');
});

test('RN-ACAD-181 (C4): denegar por defecto, un permiso con ámbito sin resolutor no da acceso a un pase diario con clase', function (): void {
    $s = rollWorld('rl-c4');
    // P (clase) no alcanza un pase diario existente: detalle, edición y borrado son 404.
    $daily = Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04'))->assertCreated()->json('public_id');

    Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$daily}")->assertNotFound();
    Att::send($s, $s['users']['p'], 'PUT', "/attendance-rolls/{$daily}", ['version' => 1, 'marks' => []])->assertNotFound();
    Att::send($s, $s['users']['ajeno'], 'DELETE', "/attendance-rolls/{$daily}")->assertNotFound();
    // Y el alta de un diario con `clase` es 404 y no deja nada.
    Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-05'))->assertNotFound();
    expect(Att::inTenant($s, fn () => AttendanceRoll::withTrashed()->count()))->toBe(1);
});

test('RN-ACAD-181 (C5): el límite de tasa del alta cuenta todos los intentos y responde 429 con Retry-After', function (): void {
    $s = rollWorld('rl-rate');
    config(['asistencia.roll_write_rate_limit' => ['attempts' => 3, 'decay_seconds' => 3600]]);

    for ($i = 0; $i < 3; $i++) {
        rollPost($s, 'p', [], ROLL_TUESDAY, 'sessionQ')->assertNotFound();
    }

    $limited = rollPost($s, 'p', [], ROLL_MONDAY)->assertStatus(429);
    expect($limited->headers->get('Retry-After'))->not->toBeNull();
    // Es por usuario: otro no está limitado.
    rollPost($s, 'q', [], ROLL_TUESDAY, 'sessionQ')->assertCreated();
});

test('CA-ACAD-173 RN-ACAD-183: una asignación retirada deja de dar alcance en la petición siguiente; sin asignación, listado vacío y 404', function (): void {
    $s = rollWorld('rl-173');
    $id = rollPost($s, 'p')->assertCreated()->json('public_id');
    $year = $s['year']->public_id;
    Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$id}")->assertOk();

    Att::as($s, fn () => TeachingAssignment::query()->where('user_id', $s['users']['p']->id)->firstOrFail()->delete());

    Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$id}")->assertNotFound();
    expect(Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls?academic_year={$year}")->assertOk()->json('data'))->toBe([]);
});

test('CA-ACAD-174 AR-07: sin sesión 401, sin permiso 403 y con el módulo no contratado 403 module-disabled antes del permiso', function (): void {
    $s = rollWorld('rl-174');
    $nobody = Api::userWith($s['tenant'], $s['admin'], 'nadie', ['alumno.leer']);
    $id = rollPost($s, 'p')->assertCreated()->json('public_id');
    $routes = [['GET', '/attendance/day-sheet'], ['GET', '/attendance-rolls'], ['POST', '/attendance-rolls'], ['GET', "/attendance-rolls/{$id}"], ['PUT', "/attendance-rolls/{$id}"], ['DELETE', "/attendance-rolls/{$id}"]];

    foreach ($routes as [$method, $path]) {
        Att::send($s, null, $method, $path)->assertUnauthorized();
        Att::send($s, $nobody, $method, $path)->assertForbidden();
    }

    Att::inTenant($s, function (): void {
        DB::connection('pgsql_platform')->table('module_subscriptions')->where('module_code', 'asistencia')->update(['enabled' => false]);
        Cache::forget('modules:asistencia:enabled');
    });

    foreach ($routes as [$method, $path]) {
        $r = Att::send($s, $nobody, $method, $path)->assertForbidden();
        expect($r->json('type'))->toBe('urn:pge:error:module-disabled');
    }
});

test('CA-ACAD-175 INV-001: con dos centros ningún endpoint lee ni toca los pases del otro y un public_id ajeno es 404 o 422 de su campo', function (): void {
    $a = rollWorld('rl-175a');
    $b = rollWorld('rl-175b');
    $aId = rollPost($a, 'p', [0 => 'falta'])->assertCreated()->json('public_id');
    rollPost($b, 'p', [0 => 'falta'])->assertCreated();

    // Desde B, el pase de A no existe.
    Att::send($b, $b['users']['todos'], 'GET', "/attendance-rolls/{$aId}")->assertNotFound();
    Att::send($b, $b['users']['todos'], 'PUT', "/attendance-rolls/{$aId}", ['version' => 1, 'marks' => []])->assertNotFound();
    Att::send($b, $b['users']['todos'], 'DELETE', "/attendance-rolls/{$aId}")->assertNotFound();
    expect(array_column(Att::send($b, $b['users']['todos'], 'GET', "/attendance-rolls?academic_year={$b['year']->public_id}")->json('data'), 'public_id'))->not->toContain($aId);
    // Una matrícula del otro centro en el cuerpo: 422 de su campo, sin nombres.
    $foreign = rollEnrollment($a, 0);
    $r = rollPost($b, 'p', [], '2026-11-09', 'sessionP', ['marks' => [['enrollment' => $foreign, 'type' => 'falta']]])->assertStatus(422);
    expect($r->json('errors.marks.0.code'))->toBe('asistencia.validation.enrollment_not_in_roll_group')
        ->and(json_encode($r->json()))->not->toContain('Alumno');
    // La sesión del otro centro: 404 con `clase`.
    rollPost($b, 'p', [], ROLL_MONDAY, null, ['timetable_session' => Att::publicOf($a, 'timetable_sessions', $a['ids']['sessionP'])])->assertNotFound();
});

test('CA-ACAD-176 RN-ACAD-162 ADR-029: ninguna respuesta lleva ids internos, foto, documento, nacimiento ni contacto', function (): void {
    $s = rollWorld('rl-176');
    $created = rollPost($s, 'p', [0 => 'falta'])->assertCreated();
    $id = $created->json('public_id');
    $responses = [
        $created->json(),
        Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls/{$id}")->json(),
        Att::send($s, $s['users']['p'], 'GET', "/attendance-rolls?academic_year={$s['year']->public_id}")->json(),
        Att::send($s, $s['users']['p'], 'GET', '/attendance/day-sheet?date='.ROLL_MONDAY)->json(),
    ];
    $keys = [];
    array_walk_recursive($responses, function ($value, $key) use (&$keys): void {
        $keys[] = (string) $key;
    });

    foreach (array_unique($keys) as $key) {
        expect($key)->not->toMatch('/(^id$|(?<!public)_id$|photo|document|birth|phone|email|address)/');
    }
});
