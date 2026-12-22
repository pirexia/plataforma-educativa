<?php

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AsistenciaTestHelpers as Att;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-ACAD-003, asistencia.md §3.7 y §11.2 (decisión del usuario del 2026-12-22), RN-ACAD-194 a -196, CA-ACAD-201 a -207, -209 y -210, INV-003,
// INV-008, INV-015: toda respuesta con marcas de asistencia, o recuentos derivados de ellas, deja filas `read` sin valores antes de salir.

afterEach(function (): void {
    $GLOBALS['attendance_audit_down'] = false;
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> 2A con dos pases diarios: el del día 3 con dos marcas y el del día 4 sin ninguna. */
function readAuditWorld(string $slug): array
{
    $s = Att::world($slug);
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.aprobar']);
    $roster = [$s['enrollments'][0], $s['enrollments'][1]];
    $s['con'] = Att::roll($s, 'groupA', null, '2026-11-03', $roster);
    $s['sin'] = Att::roll($s, 'groupA', null, '2026-11-04', $roster);
    Att::mark($s, $s['con'], $s['enrollments'][0]);
    Att::mark($s, $s['con'], $s['enrollments'][1], 'retraso');

    return $s;
}

/** @return list<array<string, mixed>> filas `read` del centro, en orden, solo con lo que se comprueba. */
function readAuditRows(array $s): array
{
    return Att::inTenant($s, fn (): array => AuditLog::query()->where('event', 'read')->orderBy('id')->get()
        ->map(fn (AuditLog $l): array => [
            'actor' => (int) $l->actor_user_id, 'type' => $l->auditable_type, 'subject' => $l->auditable_public_id,
            'changes' => $l->changes, 'context' => $l->context,
        ])->all());
}

function readAuditRow(array $s, string $type, string $subject, array $context, string $who = 'todos'): array
{
    return ['actor' => (int) $s['users'][$who]->id, 'type' => $type, 'subject' => $subject, 'changes' => null, 'context' => $context];
}

function readAuditGet(array $s, string $path, string $who = 'todos')
{
    return Att::send($s, $s['users'][$who], 'GET', $path);
}

test('CA-ACAD-201 RN-ACAD-194 RN-ACAD-195: ver un pase deja una fila read sobre el pase, con marcas y sin ellas', function (): void {
    $s = readAuditWorld('ra-201');

    readAuditGet($s, "/attendance-rolls/{$s['con']->public_id}")->assertOk()->assertJsonCount(2, 'marks');
    readAuditGet($s, "/attendance-rolls/{$s['sin']->public_id}")->assertOk()->assertJsonCount(0, 'marks');

    expect(readAuditRows($s))->toEqual([
        readAuditRow($s, 'attendance_roll', $s['con']->public_id, ['purpose' => 'pase', 'entries' => 2]),
        readAuditRow($s, 'attendance_roll', $s['sin']->public_id, ['purpose' => 'pase', 'entries' => 0]),
    ]);
});

test('CA-ACAD-202 RN-ACAD-195: el listado y la hoja del día dejan una fila por pase con marcas y ninguna por los pases sin marcas', function (): void {
    $s = readAuditWorld('ra-202');
    $year = $s['year']->public_id;
    $group = Att::publicOf($s, 'groups', $s['ids']['groupA']);

    readAuditGet($s, "/attendance-rolls?academic_year={$year}")->assertOk()->assertJsonCount(2, 'data');
    readAuditGet($s, "/attendance/day-sheet?date=2026-11-03&group={$group}")->assertOk()->assertJsonCount(2, 'entries.0.roll.marks');
    readAuditGet($s, "/attendance/day-sheet?date=2026-11-04&group={$group}")->assertOk()->assertJsonCount(0, 'entries.0.roll.marks');

    expect(readAuditRows($s))->toEqual([
        readAuditRow($s, 'attendance_roll', $s['con']->public_id, ['purpose' => 'listado_pases', 'entries' => 2]),
        readAuditRow($s, 'attendance_roll', $s['con']->public_id, ['purpose' => 'hoja_del_dia', 'entries' => 2]),
    ]);
});

test('CA-ACAD-203 RN-ACAD-194 RN-ACAD-195: las marcas de una matrícula dejan una fila sobre la matrícula, también sin marcas, y el resumen una sobre el grupo', function (): void {
    $s = readAuditWorld('ra-203');
    $e0 = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $e2 = Att::publicOf($s, 'enrollments', $s['enrollments'][2]);
    $group = Att::publicOf($s, 'groups', $s['ids']['groupA']);

    readAuditGet($s, "/attendance-marks?enrollment={$e0}")->assertOk()->assertJsonCount(1, 'data');
    readAuditGet($s, "/attendance-marks?enrollment={$e2}&from=2026-11-01&to=2026-11-30")->assertOk()->assertJsonCount(0, 'data');
    readAuditGet($s, "/attendance-summary?group={$group}&from=2026-11-01&to=2026-11-30")->assertOk()->assertJsonCount(2, 'rows');

    expect(readAuditRows($s))->toEqual([
        readAuditRow($s, 'alum_enrollment', $e0, ['purpose' => 'informe_alumno', 'entries' => 1]),
        readAuditRow($s, 'alum_enrollment', $e2, ['purpose' => 'informe_alumno', 'entries' => 0, 'from' => '2026-11-01', 'to' => '2026-11-30']),
        readAuditRow($s, 'group', $group, ['purpose' => 'informe_grupo', 'entries' => 2, 'from' => '2026-11-01', 'to' => '2026-11-30']),
    ]);
});

test('CA-ACAD-204 RN-ACAD-194: la bandeja deja una fila por alerta devuelta y atender deja la suya aunque ya estuviera atendida', function (): void {
    $s = readAuditWorld('ra-204');
    $one = Att::alert($s, $s['enrollments'][0], 'groupA');
    $two = Att::alert($s, $s['enrollments'][1], 'groupA');

    readAuditGet($s, "/attendance-alerts?academic_year={$s['year']->public_id}")->assertOk()->assertJsonCount(2, 'data');

    foreach ([1, 2] as $_) {
        Att::send($s, $s['users']['todos'], 'PATCH', "/attendance-alerts/{$one->public_id}", ['status' => 'atendida'])->assertOk();
    }

    $context = ['purpose' => 'alertas', 'entries' => 1];
    $rows = readAuditRows($s);
    expect($rows)->toHaveCount(4)
        ->and(array_column(array_slice($rows, 0, 2), 'subject'))->toEqualCanonicalizing([$one->public_id, $two->public_id])
        ->and(array_slice($rows, 2))->toEqual(array_fill(0, 2, readAuditRow($s, 'attendance_alert', $one->public_id, $context)));
});

test('CA-ACAD-205 RN-ACAD-194: corregir un pase deja su lectura sin cambios efectivos y en el 409 de versión caducada; el alta no, y repetir su clave sí', function (): void {
    $s = readAuditWorld('ra-205');
    $e0 = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $e1 = Att::publicOf($s, 'enrollments', $s['enrollments'][1]);
    $same = [['enrollment' => $e0, 'type' => 'falta'], ['enrollment' => $e1, 'type' => 'retraso']];
    $path = "/attendance-rolls/{$s['con']->public_id}";
    $version = (int) Att::inTenant($s, fn () => $s['con']->refresh()->version);

    Att::send($s, $s['users']['todos'], 'PUT', $path, ['version' => $version, 'marks' => $same])->assertOk()->assertJsonPath('version', $version);
    Att::send($s, $s['users']['todos'], 'PUT', $path, ['version' => $version + 5, 'marks' => $same])->assertConflict()->assertJsonCount(2, 'errors.version.0.params.marks');

    $row = readAuditRow($s, 'attendance_roll', $s['con']->public_id, ['purpose' => 'correccion_pase', 'entries' => 2]);
    expect(readAuditRows($s))->toEqual([$row, $row]);

    // Quitar una marca: `entries` es lo que se devuelve, no lo que había. Con una justificada, el 422 dice cuál y también consta.
    Att::send($s, $s['users']['todos'], 'PUT', $path, ['version' => $version, 'marks' => [$same[0]]])->assertOk()->assertJsonCount(1, 'marks');
    Att::send($s, $s['users']['todos'], 'POST', '/attendance-justifications', ['enrollment' => $e0, 'from' => '2026-11-03', 'to' => '2026-11-03'])->assertOk();
    Att::send($s, $s['users']['todos'], 'PUT', $path, ['version' => $version + 1, 'marks' => []])->assertUnprocessable()->assertJsonPath('errors.marks.0.code', 'asistencia.validation.mark_justified');
    $one = readAuditRow($s, 'attendance_roll', $s['con']->public_id, ['purpose' => 'correccion_pase', 'entries' => 1]);
    $rows = readAuditRows($s);
    expect($rows)->toHaveCount(5)->and($rows[2])->toEqual($one)->and($rows[4])->toEqual($one);

    // Alta: quien la hace acaba de escribir esas marcas (queda su `created`). Repetir la clave vuelve a leer el pase.
    $body = Att::body($s, '2026-11-05', [0 => 'falta']);
    $key = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    $created = Att::send($s, $s['users']['todos'], 'POST', '/attendance-rolls', $body, $key)->assertCreated()->json('public_id');
    expect(readAuditRows($s))->toHaveCount(5);

    Att::send($s, $s['users']['todos'], 'POST', '/attendance-rolls', $body, $key)->assertCreated()->assertJsonPath('public_id', $created);
    expect(array_slice(readAuditRows($s), 5))->toEqual([readAuditRow($s, 'attendance_roll', $created, ['purpose' => 'pase', 'entries' => 1])]);
});

test('CA-ACAD-209 RN-ACAD-194: justificar un intervalo deja una fila con el recuento devuelto, también si es cero', function (): void {
    $s = readAuditWorld('ra-209');
    $e0 = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $body = ['enrollment' => $e0, 'from' => '2026-11-01', 'to' => '2026-11-30'];

    Att::send($s, $s['users']['todos'], 'POST', '/attendance-justifications', $body)->assertOk()->assertJsonPath('justified', 1);
    Att::send($s, $s['users']['todos'], 'POST', '/attendance-justifications', $body)->assertOk()->assertJsonPath('justified', 0);

    $row = fn (int $n): array => readAuditRow($s, 'alum_enrollment', $e0, ['purpose' => 'justificacion', 'entries' => $n, 'from' => '2026-11-01', 'to' => '2026-11-30']);
    expect(readAuditRows($s))->toEqual([$row(1), $row(0)]);
});

test('CA-ACAD-210 RN-ACAD-194 RN-ACAD-182: la consulta de la familia deja su fila con el tutor como actor; la de un alumno ajeno, ninguna', function (): void {
    $s = readAuditWorld('ra-210');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $s['users']['tutor'] = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor0', ['asistencia.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $s['users']['tutor'], $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    $before = count(readAuditRows($s));
    $own = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);

    readAuditGet($s, "/attendance-marks?enrollment={$own}", 'tutor')->assertOk()->assertJsonCount(1, 'data');
    readAuditGet($s, '/attendance-marks?enrollment='.Att::publicOf($s, 'enrollments', $s['enrollments'][1]), 'tutor')->assertNotFound();

    expect(array_slice(readAuditRows($s), $before))->toEqual([readAuditRow($s, 'alum_enrollment', $own, ['purpose' => 'informe_alumno', 'entries' => 1], 'tutor')]);
});

test('CA-ACAD-206 RN-ACAD-196 RN-ACAD-183: lo que responde 404, 403 o 422 no deja fila read, y las filas no llevan nombres ni tipos de marca', function (): void {
    $s = readAuditWorld('ra-206');
    $e0 = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $group = Att::publicOf($s, 'groups', $s['ids']['groupA']);

    // R solo da clase en 2B.
    readAuditGet($s, "/attendance-rolls/{$s['con']->public_id}", 'r')->assertNotFound();
    readAuditGet($s, "/attendance-marks?enrollment={$e0}", 'r')->assertNotFound();
    readAuditGet($s, "/attendance-summary?group={$group}&from=2026-11-01&to=2026-11-30", 'r')->assertNotFound();
    readAuditGet($s, '/attendance-marks')->assertUnprocessable();
    readAuditGet($s, '/attendance-settings', 'r')->assertForbidden();
    expect(readAuditRows($s))->toBe([]);

    $name = readAuditGet($s, "/attendance-rolls/{$s['con']->public_id}")->assertOk()->json('marks.0.name');
    $stored = json_encode(readAuditRows($s), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    expect($name)->not->toBe('')
        ->and($stored)->not->toContain($name)->not->toContain('falta')->not->toContain('retraso');
});

test('CA-ACAD-207 RN-ACAD-194: si la fila read no se puede escribir, ninguna lectura devuelve datos', function (): void {
    $s = readAuditWorld('ra-207');
    Att::alert($s, $s['enrollments'][0], 'groupA');
    $e0 = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    $group = Att::publicOf($s, 'groups', $s['ids']['groupA']);
    $year = $s['year']->public_id;
    $paths = [
        "/attendance-rolls/{$s['con']->public_id}",
        "/attendance-rolls?academic_year={$year}",
        "/attendance/day-sheet?date=2026-11-03&group={$group}",
        "/attendance-marks?enrollment={$e0}",
        "/attendance-summary?group={$group}&from=2026-11-01&to=2026-11-30",
        "/attendance-alerts?academic_year={$year}",
    ];

    // `AuditRecorder` es final: se rompe el modelo, y solo mientras la bandera está activa.
    AuditLog::creating(function (AuditLog $log): void {
        if (($GLOBALS['attendance_audit_down'] ?? false) && $log->event === 'read') {
            throw new RuntimeException('auditoría caída');
        }
    });

    foreach ($paths as $path) {
        $GLOBALS['attendance_audit_down'] = true;
        $response = readAuditGet($s, $path);
        $GLOBALS['attendance_audit_down'] = false;

        expect($response->getStatusCode())->toBe(500, $path)
            ->and($response->getContent())->not->toContain($e0)->not->toContain('"marks"')->not->toContain('"rows"');
        readAuditGet($s, $path)->assertOk();
    }
});

test('RN-ACAD-194 INV-015: toda ruta GET de asistencia está clasificada (audita su lectura o consta por qué no)', function (): void {
    $audited = ['asistencia.day-sheet', 'asistencia.rolls.index', 'asistencia.rolls.show', 'asistencia.marks.index', 'asistencia.summary', 'asistencia.alerts.index'];
    // Los ajustes son un umbral del centro, sin datos de personas.
    $withoutPersonalData = ['asistencia.settings.show'];

    $names = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r): bool => in_array('GET', $r->methods(), true) && str_starts_with((string) $r->getName(), 'asistencia.'))
        ->map(fn ($r): string => (string) $r->getName())->unique()->values()->all();

    expect($names)->toEqualCanonicalizing([...$audited, ...$withoutPersonalData]);
});
