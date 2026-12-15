<?php

use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2 T2), asistencia.md §6.1 endpoint 1, RN-ACAD-177, RN-ACAD-162, RN-ACAD-183, CA-ACAD-173, CA-ACAD-179,
// INV-002, INV-001, INV-015: hoja del día.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> */
function sheetWorld(string $slug): array
{
    $s = Att::world($slug);
    $all = ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar'];
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', array_fill_keys($all, 'grupo'));
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', $all);
    $s['users']['sin'] = Api::userWithScopes($s['tenant'], $s['admin'], 'sinasignacion', ['asistencia.leer' => 'clase']);

    return $s;
}

function sheet(array $s, string $who, string $query): TestResponse
{
    return Att::send($s, $s['users'][$who], 'GET', "/attendance/day-sheet?{$query}");
}

test('CA-ACAD-179 RN-ACAD-177 INV-002: con group, solo se devuelve la lista de un grupo que el actor alcanza; si no, 404 sin ningún nombre de 2B', function (): void {
    $s = sheetWorld('ds-179');
    $a = Att::publicOf($s, 'groups', $s['ids']['groupA']);
    $b = Att::publicOf($s, 'groups', $s['ids']['groupB']);
    $date = 'date=2026-11-04';

    // Sin ningún pase todavía.
    $p = sheet($s, 'p', "{$date}&group={$a}")->assertOk();
    $names = array_column($p->json('entries.0.roster'), 'name');
    expect($p->json('entries'))->toHaveCount(1)
        ->and($p->json('entries.0.kind'))->toBe('diaria')
        ->and($names)->toBe(['Alumno Dos', 'Alumno Uno'])
        ->and($p->json('entries.0.roll'))->toBeNull();

    $forbidden = sheet($s, 'p', "{$date}&group={$b}")->assertNotFound();
    expect(json_encode($forbidden->json()))->not->toContain('Alumno');

    sheet($s, 't', "{$date}&group={$a}")->assertOk();
    sheet($s, 't', "{$date}&group={$b}")->assertNotFound();
    sheet($s, 'todos', "{$date}&group={$a}")->assertOk();
    expect(array_column(sheet($s, 'todos', "{$date}&group={$b}")->assertOk()->json('entries.0.roster'), 'name'))->toBe(['Alumno Tres']);

    // Inexistente, de otro centro y sin asignación: 404 indistinguible.
    $other = Att::world('ds-179b');
    $shape = function ($r): array {
        $body = $r->json();
        unset($body['request_id']);

        return [$r->status(), $body];
    };
    $ghost = $shape(sheet($s, 'p', "{$date}&group=01ARZ3NDEKTSV4RRFFQ69G5FAV"));
    expect($ghost[0])->toBe(404)
        ->and($shape(sheet($s, 'p', "{$date}&group=".Att::publicOf($other, 'groups', $other['ids']['groupA']))))->toEqual($ghost)
        ->and($shape(sheet($s, 'p', "{$date}&group={$b}")))->toEqual($ghost)
        ->and($shape(sheet($s, 'sin', "{$date}&group={$a}")))->toEqual($ghost);
});

test('RN-ACAD-177 CA-ACAD-173: sin group solo las sesiones propias del día, con su pase si existe; sin asignación, hoja vacía', function (): void {
    $s = sheetWorld('ds-sessions');
    $monday = '2026-11-02';

    $sheet = sheet($s, 'p', "date={$monday}")->assertOk();
    expect($sheet->json('date'))->toBe($monday)
        ->and($sheet->json('entries'))->toHaveCount(1)
        ->and($sheet->json('entries.0.kind'))->toBe('sesion')
        ->and($sheet->json('entries.0.subject.code'))->toBe('MAT')
        ->and($sheet->json('entries.0.timetable_session.starts_at'))->toBe('08:30')
        ->and($sheet->json('entries.0.roster'))->toHaveCount(2)
        ->and($sheet->json('entries.0.roll'))->toBeNull();

    // Un martes P no tiene sesiones; Q sí (LEN); quien no tiene asignación, nada.
    expect(sheet($s, 'p', 'date=2026-11-03')->json('entries'))->toBe([])
        ->and(sheet($s, 'q', 'date=2026-11-03')->json('entries.0.subject.code'))->toBe('LEN')
        ->and(sheet($s, 'sin', "date={$monday}")->assertOk()->json('entries'))->toBe([]);

    // Con el pase hecho aparece su versión y sus marcas.
    Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', Att::body($s, $monday, [0 => 'falta'], 'sessionP'))->assertCreated();
    $after = sheet($s, 'p', "date={$monday}")->assertOk();
    expect($after->json('entries.0.roll.version'))->toBe(1)
        ->and($after->json('entries.0.roll.marks'))->toHaveCount(1)
        ->and($after->json('entries.0.roll.marks.0.type'))->toBe('falta');

    // Otro docente de la misma fecha no ve el pase de P en su hoja.
    expect(sheet($s, 'r', "date={$monday}")->json('entries.0.roll'))->toBeNull();

    // Una fecha fuera del curso activo: hoja vacía.
    expect(sheet($s, 'p', 'date=2025-01-06')->assertOk()->json('entries'))->toBe([]);
});

test('RN-ACAD-181 RN-ACAD-174: solo AttendanceRollService toma el bloqueo de serialización de los pases', function (): void {
    $holders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules/Asistencia'))) as $file) {
        if ($file->isFile() && ! str_contains($file->getPathname(), '/Database/') && str_ends_with($file->getFilename(), '.php') && str_contains((string) file_get_contents($file->getPathname()), 'pg_advisory_xact_lock')) {
            $holders[] = $file->getFilename();
        }
    }

    expect($holders)->toBe(['AttendanceRollService.php'])
        ->and(AttendanceRoll::class)->toBeString();
});
