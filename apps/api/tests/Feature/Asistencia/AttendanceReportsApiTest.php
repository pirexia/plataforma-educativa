<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AsistenciaTestHelpers as Att;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-ACAD-003 (1.13-b T2), asistencia.md §3.5 §6.1, RN-ACAD-187 a -189, RN-ACAD-167, RN-ACAD-182, RN-ACAD-183, RN-ACAD-160,
// CA-ACAD-161, CA-ACAD-182, CA-ACAD-183, CA-ACAD-186, CA-ACAD-189, INV-001, INV-002, INV-008, INV-015: endpoints 7 y 8 (marcas de una
// matrícula y resumen de un grupo en un intervalo) y la lectura por la familia (`unidad_familiar`).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Centro de prueba con datos fijos en 2A (alumnos 0 y 1) y 2B (alumno 2):
 *  - pases diarios de 2A: 2026-11-03 (falta del 0, retraso del 1) y 2026-11-04 (falta justificada del 0);
 *  - pases de MAT (P): 2026-11-02 (retraso del 0) y 2026-11-09 (falta del 0, falta justificada del 1);
 *  - pase de LEN (Q): 2026-11-10 (falta del 0);
 *  - un pase de MAT de 2B (R) con una falta del 2.
 *
 * @return array<string, mixed>
 */
function repWorld(string $slug): array
{
    $s = Att::world($slug);
    [$e0, $e1, $e2] = $s['enrollments'];
    $roll = fn (string $group, ?string $session, string $date, array $roster) => Att::roll($s, $group, $session, $date, $roster);
    $mark = function ($r, int $e, string $type = 'falta', bool $justified = false) use ($s): void {
        $m = Att::mark($s, $r, $e, $type);

        if ($justified) {
            Att::as($s, fn () => $m->forceFill(['justified_at' => now(), 'justified_by' => $s['admin']->id])->save());
        }
    };

    $d3 = $roll('groupA', null, '2026-11-03', [$e0, $e1]);
    $d4 = $roll('groupA', null, '2026-11-04', [$e0, $e1]);
    $m2 = $roll('groupA', 'sessionP', '2026-11-02', [$e0, $e1]);
    $m9 = $roll('groupA', 'sessionP', '2026-11-09', [$e0, $e1]);
    $l10 = $roll('groupA', 'sessionQ', '2026-11-10', [$e0, $e1]);
    $b = $roll('groupB', 'sessionR', '2026-11-02', [$e2]);

    $mark($d3, $e0);
    $mark($d3, $e1, 'retraso');
    $mark($d4, $e0, 'falta', true);
    $mark($m2, $e0, 'retraso');
    $mark($m9, $e0);
    $mark($m9, $e1, 'falta', true);
    $mark($l10, $e0);
    $mark($b, $e2);

    $s['rolls'] = compact('d3', 'd4', 'm2', 'm9', 'l10', 'b');
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', ['asistencia.leer']);
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['asistencia.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();

    return $s;
}

function repSummary(array $s, string $who, string $group = 'groupA', string $from = '2026-11-01', string $to = '2026-11-30')
{
    $groupId = Att::publicOf($s, 'groups', $s['ids'][$group]);

    return Att::send($s, $s['users'][$who] ?? $s['admin'], 'GET', "/attendance-summary?group={$groupId}&from={$from}&to={$to}");
}

function repEnrollment(array $s, int $position): string
{
    return Att::publicOf($s, 'enrollments', $s['enrollments'][$position]);
}

/** Fila del resumen del alumno `$position`, indexada por nombre de contador. */
function repRow(array $summary, string $enrollment): array
{
    $rows = array_values(array_filter($summary['rows'], fn (array $r): bool => $r['enrollment'] === $enrollment));
    expect($rows)->toHaveCount(1);

    return $rows[0];
}

test('CA-ACAD-182 RN-ACAD-187: el resumen de 2A devuelve una fila por matrícula con los seis contadores exactos (diario y sesión separados) y los dos denominadores', function (): void {
    $s = repWorld('rep-182');

    $r = repSummary($s, 'todos')->assertOk();
    $e0 = repRow($r->json(), repEnrollment($s, 0));
    $e1 = repRow($r->json(), repEnrollment($s, 1));

    expect(array_column($r->json('rows'), 'enrollment'))->toHaveCount(2)
        ->and($r->json('from'))->toBe('2026-11-01')
        ->and($e0['daily'])->toBe(['rolls' => 2, 'absences_unjustified' => 1, 'absences_justified' => 1, 'tardies' => 0])
        ->and($e0['session'])->toBe(['rolls' => 3, 'absences_unjustified' => 2, 'absences_justified' => 0, 'tardies' => 1])
        ->and($e1['daily'])->toBe(['rolls' => 2, 'absences_unjustified' => 0, 'absences_justified' => 0, 'tardies' => 1])
        ->and($e1['session'])->toBe(['rolls' => 3, 'absences_unjustified' => 0, 'absences_justified' => 1, 'tardies' => 0])
        ->and($e0['name'])->toBe('Alumno Uno')
        // Totales del grupo: suma de `roster_size` de sus pases, sin mezclar un día con una sesión.
        ->and($r->json('totals'))->toBe(['daily' => ['rolls' => 2, 'roster_total' => 4], 'session' => ['rolls' => 3, 'roster_total' => 6]]);

    // Un intervalo sin pases: sin filas y totales a cero.
    $empty = repSummary($s, 'todos', 'groupA', '2026-12-01', '2026-12-31')->assertOk();
    expect($empty->json('rows'))->toBe([])
        ->and($empty->json('totals.daily'))->toBe(['rolls' => 0, 'roster_total' => 0]);
});

test('CA-ACAD-182 RN-ACAD-180 RN-ACAD-187: con ámbito clase solo cuentan los pases alcanzados (P solo ve MAT)', function (): void {
    $s = repWorld('rep-182c');

    $r = repSummary($s, 'p')->assertOk();
    $e0 = repRow($r->json(), repEnrollment($s, 0));

    expect($r->json('totals'))->toBe(['daily' => ['rolls' => 0, 'roster_total' => 0], 'session' => ['rolls' => 2, 'roster_total' => 4]])
        ->and($e0['daily']['rolls'])->toBe(0)
        ->and($e0['session'])->toBe(['rolls' => 2, 'absences_unjustified' => 1, 'absences_justified' => 0, 'tardies' => 1]);
    // 2B no es de P (clase en 2A): 404 idéntico a un grupo inexistente.
    repSummary($s, 'p', 'groupB')->assertNotFound();
});

test('CA-ACAD-182 RN-ACAD-189: un intervalo fuera del curso del grupo es 422 range_outside_academic_year; to anterior a from, 422; faltan parámetros, 422', function (): void {
    $s = repWorld('rep-189');

    $r = repSummary($s, 'todos', 'groupA', '2026-06-01', '2026-10-30')->assertStatus(422);
    expect($r->json('errors.from.0.code'))->toBe('asistencia.validation.range_outside_academic_year');
    repSummary($s, 'todos', 'groupA', '2026-11-01', '2027-07-30')->assertStatus(422);
    repSummary($s, 'todos', 'groupA', '2026-11-30', '2026-11-01')->assertStatus(422);
    Att::send($s, $s['users']['todos'], 'GET', '/attendance-summary?from=2026-11-01&to=2026-11-30')->assertStatus(422);
});

test('CA-ACAD-182 RN-ACAD-167: tras un cambio de grupo de matrículas, el resumen de 2A del mismo intervalo es idéntico y no se puede marcar a quien llegó después', function (): void {
    $s = repWorld('rep-167');
    $before = repSummary($s, 'todos')->assertOk()->json();
    [, $e1, $e2] = $s['enrollments'];

    // El alumno 1 pasa a 2B y el 2 pasa a 2A (cambio de grupo).
    Att::as($s, function () use ($s, $e1, $e2): void {
        DB::table('enrollments')->where('id', $e1)->update(['group_id' => $s['ids']['groupB']]);
        DB::table('enrollments')->where('id', $e2)->update(['group_id' => $s['ids']['groupA']]);
    });

    expect(repSummary($s, 'todos')->assertOk()->json())->toBe($before);

    // Añadir una marca para quien llegó después a un pase ya guardado: 422.
    $roll = Att::publicOf($s, 'attendance_rolls', (int) $s['rolls']['d3']->id);
    $marks = [['enrollment' => repEnrollment($s, 0), 'type' => 'falta'], ['enrollment' => repEnrollment($s, 2), 'type' => 'falta']];
    $s['users']['edit'] = Api::userWith($s['tenant'], $s['admin'], 'editor', ['asistencia.leer', 'asistencia.actualizar']);
    Att::send($s, $s['users']['edit'], 'PUT', "/attendance-rolls/{$roll}", ['version' => 1, 'marks' => $marks])->assertStatus(422)->assertJsonPath('errors.marks.0.code', 'asistencia.validation.enrollment_not_in_roll_group');
});

test('CA-ACAD-183 RN-ACAD-188: las marcas de una matrícula salen paginadas, por fecha descendente, con asignatura y franja de las de sesión', function (): void {
    $s = repWorld('rep-183');
    $e0 = repEnrollment($s, 0);

    $r = Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}")->assertOk();
    expect(array_column($r->json('data'), 'date'))->toBe(['2026-11-10', '2026-11-09', '2026-11-04', '2026-11-03', '2026-11-02'])
        ->and($r->json('meta'))->toMatchArray(['current_page' => 1, 'per_page' => 25, 'total' => 5, 'last_page' => 1])
        ->and($r->json('data.0'))->toMatchArray(['kind' => 'sesion', 'type' => 'falta', 'justified' => false])
        ->and($r->json('data.0.subject.code'))->toBe('LEN')
        ->and($r->json('data.1.subject.code'))->toBe('MAT')
        ->and($r->json('data.1.timetable_session.weekday'))->toBe(1)
        ->and($r->json('data.2'))->toMatchArray(['kind' => 'diaria', 'justified' => true, 'subject' => null, 'timetable_session' => null]);

    // Paginación y filtro por intervalo.
    $page = Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&per_page=2&page=3")->assertOk();
    expect($page->json('data'))->toHaveCount(1)->and($page->json('meta.last_page'))->toBe(3);
    $range = Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&from=2026-11-03&to=2026-11-04")->assertOk();
    expect(array_column($range->json('data'), 'date'))->toBe(['2026-11-04', '2026-11-03']);

    // Con `clase` (P): solo las marcas de sus pases (MAT).
    $p = Att::send($s, $s['users']['p'], 'GET', "/attendance-marks?enrollment={$e0}")->assertOk();
    expect(array_column($p->json('data'), 'date'))->toBe(['2026-11-09', '2026-11-02']);
});

test('CA-ACAD-183 RN-ACAD-183: sin enrollment es 422; una matrícula fuera de ámbito, inexistente o de otro centro dan el mismo 404; una en ámbito sin marcas, 200 vacío', function (): void {
    $s = repWorld('rep-183b');
    $other = repWorld('rep-183b-x');
    $get = fn (string $who, string $enrollment) => Att::send($s, $s['users'][$who], 'GET', "/attendance-marks?enrollment={$enrollment}");

    Att::send($s, $s['users']['todos'], 'GET', '/attendance-marks')->assertStatus(422);

    $shape = fn ($r): array => [$r->status(), $r->json('type'), $r->json('title'), $r->json('detail')];
    $results = [
        'ajena' => $shape($get('t', repEnrollment($s, 2))),
        'inexistente' => $shape($get('t', '01ARZ3NDEKTSV4RRFFQ69G5FAV')),
        'otro centro' => $shape($get('t', repEnrollment($other, 0))),
        'p con la de 2B' => $shape($get('p', repEnrollment($s, 2))),
    ];

    expect($results['inexistente'][0])->toBe(404);

    foreach ($results as $name => $result) {
        expect($result)->toEqual($results['inexistente'], $name);
    }

    // Una matrícula de su grupo sin ninguna marca no es un 404: es una lista vacía (centro sin pases todavía).
    $fresh = Att::world('rep-183c');
    $fresh['users']['t'] = Api::userWithScopes($fresh['tenant'], $fresh['admin'], 'tutora', ['asistencia.leer' => 'grupo']);
    Tt::send($fresh['tenant'], $fresh['admin'], 'PUT', "/groups/{$fresh['api']['group']}/tutors", ['tutors' => [$fresh['users']['t']->public_id]])->assertOk();
    $own = Att::send($fresh, $fresh['users']['t'], 'GET', '/attendance-marks?enrollment='.repEnrollment($fresh, 0))->assertOk();
    expect($own->json('data'))->toBe([]);
    Att::send($fresh, $fresh['users']['t'], 'GET', '/attendance-marks?enrollment='.repEnrollment($fresh, 2))->assertNotFound();
});

/**
 * Con un tutor legal con vínculo activo con el alumno 0 y otro con el 2 (vínculo activo), sobre `repWorld`.
 *
 * @return array<string, mixed>
 */
function repFamilyWorld(string $slug): array
{
    $s = repWorld($slug);
    $tenant = $s['tenant'];
    $admin = $s['admin'];
    $unit = Fam::unitId($tenant, $admin, 'U1');
    $person0 = Alum::person($tenant, $s['students'][0]['person']['public_id']);
    Fam::addStudent($tenant, $admin, $unit, $person0)->assertCreated();
    Fam::addStudent($tenant, $admin, $unit, Alum::person($tenant, $s['students'][2]['person']['public_id']))->assertCreated();

    $grants = ['asistencia.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar'];
    $s['users']['tutor0'] = Alum::userWithScopes($tenant, $admin, 'tutor0', $grants);
    $guardian = Fam::guardian($tenant, $admin, $s['users']['tutor0'], $unit)->assertCreated()->json('public_id');
    $s['link'] = Fam::link($tenant, $admin, $guardian, $person0)->assertCreated()->json('public_id');

    return $s;
}

test('CA-ACAD-186 RN-ACAD-182 INV-008: un tutor legal ve las marcas de su alumno solo con fecha, tipo, asignatura y justificada; la de otro alumno es 404; pases, resumen y alertas, vacío o 404; la hoja del día, 404 sin nombres', function (): void {
    $s = repFamilyWorld('rep-186');
    $tutor = $s['users']['tutor0'];
    $e0 = repEnrollment($s, 0);

    $r = Att::send($s, $tutor, 'GET', "/attendance-marks?enrollment={$e0}")->assertOk();
    expect($r->json('data'))->toHaveCount(5);

    foreach ($r->json('data') as $mark) {
        // `RN-ACAD-182`: nada de quién pasó lista ni de la franja ni de otros alumnos.
        expect(array_keys($mark))->toBe(['public_id', 'date', 'kind', 'type', 'justified', 'subject']);
    }

    expect(json_encode($r->json()))->not->toContain('taken_by', 'Alumno Dos', 'Alumno Tres');

    // La de otro alumno (aunque la familia tenga otro hijo en otra unidad) y la de un alumno del mismo grupo sin vínculo: 404.
    Att::send($s, $tutor, 'GET', '/attendance-marks?enrollment='.repEnrollment($s, 1))->assertNotFound();
    // Pases, resumen y alertas: ni los ve ni sabe si existen.
    expect(Att::send($s, $tutor, 'GET', "/attendance-rolls?academic_year={$s['year']->public_id}")->assertOk()->json('data'))->toBe([]);
    $rollId = Att::publicOf($s, 'attendance_rolls', (int) $s['rolls']['d3']->id);
    Att::send($s, $tutor, 'GET', "/attendance-rolls/{$rollId}")->assertNotFound();
    repSummary($s, 'tutor0')->assertNotFound();
    expect(Att::send($s, $tutor, 'GET', "/attendance-alerts?academic_year={$s['year']->public_id}")->assertOk()->json('data'))->toBe([]);

    // Hoja del día: con el grupo de su hijo, 404 sin ningún nombre; sin grupo, vacía.
    $group = Att::publicOf($s, 'groups', $s['ids']['groupA']);
    $sheet = Att::send($s, $tutor, 'GET', "/attendance/day-sheet?date=2026-11-03&group={$group}")->assertNotFound();
    expect(json_encode($sheet->json()))->not->toContain('Alumno');
    expect(Att::send($s, $tutor, 'GET', '/attendance/day-sheet?date=2026-11-03')->assertOk()->json('entries'))->toBe([]);
});

test('CA-ACAD-186 REQ-FAM-UNIT-002 RN-ACAD-183: con el vínculo revocado, en la petición siguiente el tutor recibe 404 en las marcas de su alumno', function (): void {
    $s = repFamilyWorld('rep-186r');
    $tutor = $s['users']['tutor0'];
    $e0 = repEnrollment($s, 0);

    Att::send($s, $tutor, 'GET', "/attendance-marks?enrollment={$e0}")->assertOk();
    Fam::call($s['tenant'], $s['admin'], 'post', "/guardian-links/{$s['link']}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    Att::send($s, $tutor, 'GET', "/attendance-marks?enrollment={$e0}")->assertNotFound();
});

test('RN-ACAD-160 CA-ACAD-161 CA-ACAD-189: con el curso cerrado, marcas y resumen son 404 sin curso_historico.leer y datos con él', function (): void {
    $s = repWorld('rep-161');
    $s['users']['hist'] = Api::userWith($s['tenant'], $s['admin'], 'historico', ['asistencia.leer', 'curso_historico.leer']);
    En::closeYear($s, $s['year']);
    $e0 = repEnrollment($s, 0);

    Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}")->assertNotFound();
    repSummary($s, 'todos')->assertNotFound();
    Att::send($s, $s['users']['hist'], 'GET', "/attendance-marks?enrollment={$e0}")->assertOk();
    expect(repSummary($s, 'hist')->assertOk()->json('rows'))->toHaveCount(2);
});

test('CA-ACAD-189 INV-001 RN-ACAD-162 ADR-029: con dos centros ni las marcas ni el resumen cruzan; y ninguna respuesta lleva ids internos, foto, documento, nacimiento ni contacto', function (): void {
    $a = repWorld('rep-iso-a');
    $b = repWorld('rep-iso-b');

    // Desde B, ni la matrícula ni el grupo de A existen.
    Att::send($b, $b['users']['todos'], 'GET', '/attendance-marks?enrollment='.repEnrollment($a, 0))->assertNotFound();
    $groupA = Att::publicOf($a, 'groups', $a['ids']['groupA']);
    Att::send($b, $b['users']['todos'], 'GET', "/attendance-summary?group={$groupA}&from=2026-11-01&to=2026-11-30")->assertNotFound();
    // Y en B solo hay lo suyo.
    $own = repSummary($b, 'todos')->assertOk();
    expect(array_column($own->json('rows'), 'enrollment'))->toEqualCanonicalizing([repEnrollment($b, 0), repEnrollment($b, 1)])
        ->and(json_encode($own->json()))->not->toContain(repEnrollment($a, 0));

    $responses = [
        $own->json(),
        Att::send($b, $b['users']['todos'], 'GET', '/attendance-marks?enrollment='.repEnrollment($b, 0))->json(),
    ];
    $keys = [];
    array_walk_recursive($responses, function ($value, $key) use (&$keys): void {
        $keys[] = (string) $key;
    });

    foreach (array_unique($keys) as $key) {
        expect($key)->not->toMatch('/(^id$|(?<!public)_id$|photo|document|birth|phone|email|address)/');
    }
});

test('CA-ACAD-183 RN-ACAD-189 RN-ACAD-188: en las marcas, from posterior a to es 422 y un extremo fuera del curso de la matrícula es 422 range_outside_academic_year, antes de consultar', function (): void {
    $s = repWorld('rep-183-range');
    $e0 = repEnrollment($s, 0);

    Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&from=2026-11-10&to=2026-11-02")->assertStatus(422);
    $r = Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&from=2026-06-01&to=2026-11-30")->assertStatus(422);
    expect($r->json('errors.from.0.code'))->toBe('asistencia.validation.range_outside_academic_year');
    Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&from=2026-11-01&to=2027-07-30")->assertStatus(422);
    Att::send($s, $s['users']['todos'], 'GET', "/attendance-marks?enrollment={$e0}&from=2026-11-01&to=2026-11-30")->assertOk();
});
