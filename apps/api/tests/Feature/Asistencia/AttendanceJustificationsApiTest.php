<?php

use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-b T2), asistencia.md §3.4 §6.1, RN-ACAD-184 a -186, RN-ACAD-171, RN-ACAD-173, RN-ACAD-183, CA-ACAD-180,
// CA-ACAD-181, CA-ACAD-189, INV-001, INV-002, INV-003, INV-010, INV-011, INV-015: endpoints 9 y 10 (justificar un intervalo y
// retirar la justificación de una marca).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Centro de prueba con la tutora T de 2A (`grupo`: pases y justificación), jefatura (`todos`: leer y aprobar), un docente P de
 * `clase` sin `asistencia.aprobar`, y tres pases diarios de 2A (2, 3 y 4 de noviembre) con una marca del alumno 0 en cada uno (una
 * de ellas, retraso) y una falta del alumno 2 (de 2B) en un pase propio.
 *
 * @return array<string, mixed>
 */
function justWorld(string $slug): array
{
    $s = Att::world($slug);
    $perms = ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar', 'asistencia.aprobar'];
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', array_fill_keys($perms, 'grupo'));
    AcadTimetableHelpers::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', ['asistencia.leer', 'asistencia.aprobar']);
    $s['users']['sinaprobar'] = Api::userWith($s['tenant'], $s['admin'], 'sinaprobar', ['asistencia.leer', 'asistencia.actualizar']);

    [$e0, $e1, $e2] = $s['enrollments'];
    $s['rolls'] = [
        'd2' => Att::roll($s, 'groupA', null, '2026-11-02', [$e0, $e1]),
        'd3' => Att::roll($s, 'groupA', null, '2026-11-03', [$e0, $e1]),
        'd4' => Att::roll($s, 'groupA', null, '2026-11-04', [$e0, $e1]),
        'b' => Att::roll($s, 'groupB', null, '2026-11-02', [$e2]),
    ];
    $s['marks'] = [
        'd2' => Att::mark($s, $s['rolls']['d2'], $e0),
        'd3' => Att::mark($s, $s['rolls']['d3'], $e0, 'retraso'),
        'd4' => Att::mark($s, $s['rolls']['d4'], $e0),
        'b' => Att::mark($s, $s['rolls']['b'], $e2),
    ];

    return $s;
}

function justPost(array $s, string $who, array $body, string|false|null $key = null)
{
    return Att::send($s, $s['users'][$who] ?? $s['admin'], 'POST', '/attendance-justifications', $body, $key);
}

function justBody(array $s, int $position, string $from, string $to): array
{
    return ['enrollment' => Att::publicOf($s, 'enrollments', $s['enrollments'][$position]), 'from' => $from, 'to' => $to];
}

test('CA-ACAD-180 RN-ACAD-184 RN-ACAD-186: justificar un intervalo justifica las marcas (faltas y retrasos) que lo cubren, guarda quién y cuándo, audita cada una y repetir da cero', function (): void {
    $s = justWorld('just-180');

    $r = justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-03'))->assertOk();
    expect($r->json())->toBe(['justified' => 2]);

    $rows = Att::inTenant($s, fn () => AttendanceMark::query()->orderBy('id')->get());
    $byRoll = $rows->keyBy('roll_id');
    $d2 = $byRoll[$s['rolls']['d2']->id];
    $d3 = $byRoll[$s['rolls']['d3']->id];
    $d4 = $byRoll[$s['rolls']['d4']->id];

    expect($d2->justified_at)->not->toBeNull()
        ->and((int) $d2->justified_by)->toBe((int) $s['users']['t']->id)
        // `RN-ACAD-186`: también se justifican los retrasos.
        ->and($d3->justified_at)->not->toBeNull()
        ->and($d4->justified_at)->toBeNull()
        ->and(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(2);

    // Repetir: ninguna marca más; ninguna entrada nueva.
    expect(justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-03'))->assertOk()->json('justified'))->toBe(0)
        ->and(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(2);

    // El resto del intervalo y una matrícula en ámbito sin marcas en él: 200 con cero, nunca 404.
    expect(justPost($s, 't', justBody($s, 1, '2026-11-02', '2026-11-04'))->assertOk()->json('justified'))->toBe(0)
        ->and(justPost($s, 't', justBody($s, 0, '2026-11-04', '2026-11-04'))->assertOk()->json('justified'))->toBe(1);
});

test('CA-ACAD-180 RN-ACAD-184: un intervalo de más de 31 días, o con hasta anterior a desde, es 422 justification_range_invalid; 31 días justos se admiten', function (): void {
    $s = justWorld('just-range');

    $long = justPost($s, 't', justBody($s, 0, '2026-10-01', '2026-11-10'))->assertStatus(422);
    expect($long->json('errors.to.0.code'))->toBe('asistencia.validation.justification_range_invalid');

    justPost($s, 't', justBody($s, 0, '2026-11-05', '2026-11-04'))->assertStatus(422)->assertJsonPath('errors.to.0.code', 'asistencia.validation.justification_range_invalid');
    justPost($s, 't', justBody($s, 0, '2026-10-05', '2026-11-04'))->assertOk();
    justPost($s, 't', justBody($s, 0, '2026-10-04', '2026-11-04'))->assertStatus(422);

    // Forma del cuerpo: faltan campos, fecha mal formada, campos extra sin efecto (sin motivo ni texto, OPEN-ACAD-48).
    justPost($s, 't', ['enrollment' => 'x'])->assertStatus(422);
    justPost($s, 't', ['enrollment' => Att::publicOf($s, 'enrollments', $s['enrollments'][0]), 'from' => '2026-13-45', 'to' => '2026-11-04'])->assertStatus(422);
});

test('CA-ACAD-180 RN-ACAD-183 CA-ACAD-189: una matrícula de 2B (fuera de ámbito), inexistente o de otro centro dan el mismo 404 y no justifican nada', function (): void {
    $s = justWorld('just-scope');
    $other = justWorld('just-scope-b');
    $foreign = Att::publicOf($other, 'enrollments', $other['enrollments'][0]);

    $shape = fn ($r): array => [$r->status(), $r->json('type'), $r->json('title'), $r->json('detail')];
    $results = [
        'ajena' => $shape(justPost($s, 't', justBody($s, 2, '2026-11-02', '2026-11-02'))),
        'inexistente' => $shape(justPost($s, 't', ['enrollment' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'from' => '2026-11-02', 'to' => '2026-11-02'])),
        'otro centro' => $shape(justPost($s, 't', ['enrollment' => $foreign, 'from' => '2026-11-02', 'to' => '2026-11-02'])),
        // El intervalo no se evalúa antes del ámbito: no es oráculo de existencia.
        'ajena con intervalo inválido' => $shape(justPost($s, 't', justBody($s, 2, '2026-01-01', '2026-12-31'))),
    ];

    expect($results['inexistente'][0])->toBe(404);

    foreach ($results as $name => $result) {
        expect($result)->toEqual($results['inexistente'], $name);
    }

    expect(Att::inTenant($s, fn () => AttendanceMark::query()->whereNotNull('justified_at')->count()))->toBe(0)
        ->and(Att::inTenant($other, fn () => AttendanceMark::query()->whereNotNull('justified_at')->count()))->toBe(0);
});

test('CA-ACAD-181 RN-ACAD-171 RN-ACAD-173 RN-ACAD-185: con una marca justificada, el PUT que la quita o la cambia es 422 mark_justified; conservarla es 200; anular el pase es 409; retirar la justificación lo desbloquea', function (): void {
    $s = justWorld('just-181');
    $enrollment = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $roll = Att::publicOf($s, 'attendance_rolls', (int) $s['rolls']['d2']->id);
    $mark = $s['marks']['d2'];
    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-02'))->assertOk();

    $put = fn (array $marks) => Att::send($s, $s['users']['t'], 'PUT', "/attendance-rolls/{$roll}", ['version' => 1, 'marks' => $marks]);

    // Quitarla o cambiarle el tipo: 422 y nada cambia (ni versión).
    $removed = $put([])->assertStatus(422);
    expect($removed->json('errors.marks.0.code'))->toBe('asistencia.validation.mark_justified')
        ->and($removed->json('errors.marks.0.params.enrollments'))->toBe([$enrollment]);
    $put([['enrollment' => $enrollment, 'type' => 'retraso']])->assertStatus(422);
    expect(Att::inTenant($s, fn () => AttendanceMark::query()->where('id', $mark->id)->value('mark_type')))->toBe('falta');

    // Conservarla y cambiar otras cosas: 200.
    $kept = $put([['enrollment' => $enrollment, 'type' => 'falta'], ['enrollment' => Att::publicOf($s, 'enrollments', $s['enrollments'][1]), 'type' => 'retraso']])->assertOk();
    expect($kept->json('version'))->toBe(2);

    // Anular el pase con una marca justificada: 409 has_dependents.
    $del = Att::send($s, $s['users']['t'], 'DELETE', "/attendance-rolls/{$roll}")->assertStatus(409);
    expect($del->json('errors.dependents.0.code'))->toBe('asistencia.conflict.has_dependents');

    // Retirar la justificación: 204, la marca vuelve a contar y la corrección que la quita ya vale.
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$mark->public_id}/justification")->assertNoContent();
    $row = Att::inTenant($s, fn () => AttendanceMark::query()->where('id', $mark->id)->first());
    expect($row->justified_at)->toBeNull()->and($row->justified_by)->toBeNull();
    Att::send($s, $s['users']['t'], 'PUT', "/attendance-rolls/{$roll}", ['version' => 2, 'marks' => [['enrollment' => Att::publicOf($s, 'enrollments', $s['enrollments'][1]), 'type' => 'retraso']]])->assertOk();
    // Y ahora sí se puede anular.
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-rolls/{$roll}")->assertNoContent();
});

test('CA-ACAD-181 RN-ACAD-185: retirar la justificación de una marca no justificada es 204 sin cambios; de una marca ajena o inexistente, 404; sin cambios no audita', function (): void {
    $s = justWorld('just-185');
    $mark = $s['marks']['d4'];

    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$mark->public_id}/justification")->assertNoContent();
    expect(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(0);

    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$s['marks']['b']->public_id}/justification")->assertNotFound();
    Att::send($s, $s['users']['t'], 'DELETE', '/attendance-marks/01ARZ3NDEKTSV4RRFFQ69G5FAV/justification')->assertNotFound();

    // Justificar y retirar audita dos veces (una por cambio efectivo).
    justPost($s, 't', justBody($s, 0, '2026-11-04', '2026-11-04'))->assertOk();
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$mark->public_id}/justification")->assertNoContent();
    expect(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(2);
});

test('RN-ACAD-184 INV-002: justificar y retirar exigen asistencia.aprobar (un docente con actualizar no puede) y el ámbito de aprobar acota', function (): void {
    $s = justWorld('just-perm');
    $body = justBody($s, 0, '2026-11-02', '2026-11-02');

    justPost($s, 'sinaprobar', $body)->assertForbidden();
    Att::send($s, $s['users']['sinaprobar'], 'DELETE', "/attendance-marks/{$s['marks']['d2']->public_id}/justification")->assertForbidden();
    // `todos` (secretaría): alcanza también 2B.
    expect(justPost($s, 'todos', justBody($s, 2, '2026-11-02', '2026-11-02'))->assertOk()->json('justified'))->toBe(1);
});

test('RN-ACAD-184 INV-011: la justificación exige Idempotency-Key; repetirla devuelve lo original sin justificar de nuevo', function (): void {
    $s = justWorld('just-idem');
    $body = justBody($s, 0, '2026-11-02', '2026-11-03');
    $key = (string) Str::ulid();

    justPost($s, 't', $body, false)->assertStatus(400);
    $first = justPost($s, 't', $body, $key)->assertOk();
    $again = justPost($s, 't', $body, $key)->assertOk();

    expect($first->json('justified'))->toBe(2)
        ->and($again->json('justified'))->toBe(2)
        ->and($again->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and(Att::auditCount($s, 'attendance_mark', 'updated'))->toBe(2);
    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-04'), $key)->assertStatus(409);
});

test('RN-ACAD-184 CA-ACAD-160: con el curso cerrado, justificar y retirar son 409 academic-year-closed y nada cambia', function (): void {
    $s = justWorld('just-closed');
    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-02'))->assertOk();
    // `closeYear` cierra el curso y la lectura de un curso cerrado exige `curso_historico.leer`: jefatura de histórico.
    $s['users']['historico'] = Api::userWith($s['tenant'], $s['admin'], 'historico', ['asistencia.leer', 'asistencia.aprobar', 'curso_historico.leer']);
    En::closeYear($s, $s['year']);

    $closed = justPost($s, 'historico', justBody($s, 0, '2026-11-03', '2026-11-04'))->assertStatus(409);
    expect($closed->json('type'))->toBe('urn:pge:error:academic-year-closed');
    Att::send($s, $s['users']['historico'], 'DELETE', "/attendance-marks/{$s['marks']['d2']->public_id}/justification")->assertStatus(409);

    expect(Att::inTenant($s, fn () => AttendanceMark::query()->whereNotNull('justified_at')->count()))->toBe(1);
});

test('RN-ACAD-160 CA-ACAD-161 CA-ACAD-189: con el curso cerrado y sin curso_historico.leer, justificar y retirar son 404', function (): void {
    $s = justWorld('just-hist');
    En::closeYear($s, $s['year']);

    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-04'))->assertNotFound();
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$s['marks']['d2']->public_id}/justification")->assertNotFound();
});

test('RN-ACAD-181 (C5) INV-002: el límite de tasa de la justificación cuenta todos los intentos (también los 404) y responde 429 con Retry-After; es por usuario', function (): void {
    $s = justWorld('just-rate');
    config(['asistencia.justification_rate_limit' => ['attempts' => 3, 'decay_seconds' => 3600]]);

    for ($i = 0; $i < 3; $i++) {
        justPost($s, 't', justBody($s, 2, '2026-11-02', '2026-11-02'))->assertNotFound();
    }

    $limited = justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-02'))->assertStatus(429);
    expect($limited->headers->get('Retry-After'))->not->toBeNull()
        ->and($limited->json('detail'))->toContain('justificaciones');
    // También cuenta retirar; otro usuario no está limitado.
    Att::send($s, $s['users']['t'], 'DELETE', "/attendance-marks/{$s['marks']['d2']->public_id}/justification")->assertStatus(429);
    expect(justPost($s, 'todos', justBody($s, 0, '2026-11-02', '2026-11-02'))->assertOk()->json('justified'))->toBe(1);
});

test('CA-ACAD-189 INV-001 RN-ACAD-162: con dos centros no se justifica nada del otro y la respuesta no lleva ids internos', function (): void {
    $a = justWorld('just-iso-a');
    $b = justWorld('just-iso-b');
    $foreignMark = $a['marks']['d2']->public_id;

    Att::send($b, $b['users']['t'], 'DELETE', "/attendance-marks/{$foreignMark}/justification")->assertNotFound();
    justPost($b, 'todos', ['enrollment' => Att::publicOf($a, 'enrollments', $a['enrollments'][0]), 'from' => '2026-11-02', 'to' => '2026-11-04'])->assertNotFound();
    expect(Att::inTenant($a, fn () => AttendanceMark::query()->whereNotNull('justified_at')->count()))->toBe(0);

    $r = justPost($a, 't', justBody($a, 0, '2026-11-02', '2026-11-04'))->assertOk();
    expect(array_keys($r->json()))->toBe(['justified']);
});

test('RN-ACAD-184 RN-ACAD-160 CA-ACAD-160: con el curso cerrado, justificar con cero marcas o con todas ya justificadas es 409 (no 200 con cero); sin curso_historico.leer, 404', function (): void {
    $s = justWorld('just-closed-empty');
    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-04'))->assertOk();
    $s['users']['historico'] = Api::userWith($s['tenant'], $s['admin'], 'historico', ['asistencia.leer', 'asistencia.aprobar', 'curso_historico.leer']);
    En::closeYear($s, $s['year']);

    // Matrícula en el pase pero sin marcas.
    expect(justPost($s, 'historico', justBody($s, 1, '2026-11-02', '2026-11-04'))->assertStatus(409)->json('type'))->toBe('urn:pge:error:academic-year-closed');
    // Todas ya justificadas (repetición idempotente).
    expect(justPost($s, 'historico', justBody($s, 0, '2026-11-02', '2026-11-04'))->assertStatus(409)->json('type'))->toBe('urn:pge:error:academic-year-closed');
    // Intervalo sin pases.
    justPost($s, 'historico', justBody($s, 0, '2026-11-20', '2026-11-21'))->assertStatus(409);
    // Curso ilegible para quien no tiene histórico.
    justPost($s, 'todos', justBody($s, 1, '2026-11-02', '2026-11-04'))->assertNotFound();
    justPost($s, 't', justBody($s, 0, '2026-11-02', '2026-11-04'))->assertNotFound();
});

test('RN-ACAD-184 INV-011 INV-001: la clave de idempotencia de la justificación es de cada usuario: otro usuario con la misma clave y cuerpo hace su propio intento y la fila guardada solo lleva el recuento', function (): void {
    $s = justWorld('just-idem-user');
    $body = justBody($s, 0, '2026-11-02', '2026-11-03');
    $key = (string) Str::ulid();

    expect(justPost($s, 't', $body, $key)->assertOk()->json('justified'))->toBe(2);

    $other = justPost($s, 'todos', $body, $key)->assertOk();
    expect($other->json('justified'))->toBe(0)
        ->and($other->headers->get('Idempotency-Replayed'))->toBeNull();

    $stored = Att::inTenant($s, fn () => DB::table('idempotency_keys')->where('idempotency_key', $key)->orderBy('id')->get());
    expect($stored)->toHaveCount(2)
        ->and(array_keys((array) json_decode($stored[0]->response_body, true)))->toBe(['justified']);
});
