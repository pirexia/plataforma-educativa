<?php

use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadTimetableHelpers;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AsistenciaTestHelpers as Att;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-ACAD-003 (1.13-b T1), asistencia.md §3.3 §7.2, RN-ACAD-182 (`unidad_familiar`: solo marcas de alumnos con vínculo activo),
// RN-ACAD-183 (fuera de ámbito = ninguna fila, sin caché entre peticiones), RN-ACAD-192 (las alertas no se ven por `clase` ni
// `unidad_familiar`), CA-ACAD-185, CA-ACAD-186 (listado y detalle, a nivel de `ScopedQuery`), CA-ACAD-189 (aislamiento y
// permisos de los endpoints 7 a 14, aquí al nivel de ámbito; los endpoints y su 404 idéntico son de T2), REQ-FAM-UNIT-002
// (custodia), ADR-044 §4.2, ADR-063 §5.2, INV-001, INV-002, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Centro de prueba con marcas: el alumno 0 y 1 de 2A (pase diario y pase de MAT) y el 2 de 2B; un tutor legal con vínculo activo
 * con el alumno 0 y otro con el alumno 2. Una alerta por alumno.
 *
 * @return array<string, mixed>
 */
function familyWorld(string $slug): array
{
    $s = Att::world($slug);
    [$e0, $e1, $e2] = $s['enrollments'];
    $s['rolls'] = [
        'daily' => Att::roll($s, 'groupA', null, '2026-11-04', [$e0, $e1]),
        'mat' => Att::roll($s, 'groupA', 'sessionP', '2026-11-02', [$e0, $e1]),
        'b' => Att::roll($s, 'groupB', 'sessionR', '2026-11-02', [$e2]),
    ];
    $s['marks'] = [
        'e0daily' => Att::mark($s, $s['rolls']['daily'], $e0),
        'e0mat' => Att::mark($s, $s['rolls']['mat'], $e0, 'retraso'),
        'e1daily' => Att::mark($s, $s['rolls']['daily'], $e1),
        'e2b' => Att::mark($s, $s['rolls']['b'], $e2),
    ];
    $s['alerts'] = [
        'e0' => Att::alert($s, $e0, 'groupA'),
        'e2' => Att::alert($s, $e2, 'groupB'),
    ];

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

    // Tutora de 2A (ámbito `grupo`), con `todos` y sin persona.
    $s['users']['t'] = Alum::userWithScopes($tenant, $admin, 'tutora', ['asistencia.leer' => 'grupo']);
    $s['users']['todos'] = Alum::userWith($tenant, $admin, 'jefatura', ['asistencia.leer']);
    $s['users']['sinpersona'] = Alum::userWithScopes($tenant, $admin, 'sin_persona', ['asistencia.leer' => 'unidad_familiar']);

    return $s;
}

/** @return list<string> `public_id` de las filas de `$class` que `$user` alcanza con `asistencia.leer` */
function familyVisible(array $s, User $user, string $class): array
{
    return Att::as($s, fn (): array => app(ScopedQuery::class)
        ->constrain($class::query(), 'asistencia', app(PermissionResolver::class)->decide($user, 'asistencia.leer'), $user)
        ->orderBy('id')->pluck('public_id')->all(), $user);
}

test('CA-ACAD-186 RN-ACAD-182: un tutor legal con vínculo activo solo alcanza las marcas de su alumno (de cualquier pase, diario y de sesión) y ninguna de otros alumnos', function (): void {
    $s = familyWorld('att-uf-marks');
    $m = $s['marks'];

    expect(familyVisible($s, $s['users']['tutor0'], AttendanceMark::class))->toBe([$m['e0daily']->public_id, $m['e0mat']->public_id]);
});

test('CA-ACAD-186 RN-ACAD-182 RN-ACAD-192: con unidad_familiar no se alcanza ningún pase (no se ve quién pasó lista) ni ninguna alerta', function (): void {
    $s = familyWorld('att-uf-rolls');

    expect(familyVisible($s, $s['users']['tutor0'], AttendanceRoll::class))->toBe([])
        ->and(familyVisible($s, $s['users']['tutor0'], AttendanceAlert::class))->toBe([]);
});

test('CA-ACAD-186 RN-ACAD-182 ADR-044 §4.2: el detalle (satisfies) sobre una marca ajena, un pase y una alerta es falso; sobre la marca de su alumno, verdadero', function (): void {
    $s = familyWorld('att-uf-detail');
    $tutor = $s['users']['tutor0'];
    $satisfies = fn ($model): bool => Att::as($s, fn (): bool => app(ScopedQuery::class)->satisfies($model, 'asistencia', app(PermissionResolver::class)->decide($tutor, 'asistencia.leer'), $tutor), $tutor);

    expect($satisfies($s['marks']['e0mat']))->toBeTrue()
        ->and($satisfies($s['marks']['e1daily']))->toBeFalse()
        ->and($satisfies($s['marks']['e2b']))->toBeFalse()
        ->and($satisfies($s['rolls']['daily']))->toBeFalse()
        ->and($satisfies($s['alerts']['e0']))->toBeFalse();
});

test('CA-ACAD-186 REQ-FAM-UNIT-002 RN-ACAD-183: con el vínculo revocado, la petición siguiente no alcanza ninguna marca', function (): void {
    $s = familyWorld('att-uf-revoked');

    expect(familyVisible($s, $s['users']['tutor0'], AttendanceMark::class))->not->toBe([]);

    Fam::call($s['tenant'], $s['admin'], 'post', "/guardian-links/{$s['link']}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();

    expect(familyVisible($s, $s['users']['tutor0'], AttendanceMark::class))->toBe([]);
});

test('RN-ACAD-182 RN-ACAD-183: un sujeto sin persona o sin faceta de tutor no alcanza nada; una matrícula dada de baja conserva sus marcas visibles para la familia', function (): void {
    $s = familyWorld('att-uf-none');

    expect(familyVisible($s, $s['users']['sinpersona'], AttendanceMark::class))->toBe([]);

    // Baja (no anulación): `RN-ACAD-175`, las marcas se conservan y la familia las sigue viendo.
    $enrollmentPublicId = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    Att::as($s, fn () => app(EnrollmentService::class)->withdraw($s['admin'], $enrollmentPublicId, ['withdrawn_on' => '2026-11-10', 'withdrawal_reason' => 'traslado']));

    expect(familyVisible($s, $s['users']['tutor0'], AttendanceMark::class))->toBe([$s['marks']['e0daily']->public_id, $s['marks']['e0mat']->public_id]);
});

test('CA-ACAD-185 RN-ACAD-192: las alertas se alcanzan por grupo y todos; no por clase ni unidad_familiar; una alerta de 2B queda fuera de la tutora de 2A', function (): void {
    $s = familyWorld('att-alert-scope');
    // T es tutora de 2A; P tiene ámbito `clase` y asigna MAT en 2A.
    AcadTimetableHelpers::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $a = $s['alerts'];

    expect(Att::visibleAlerts($s, $s['users']['t']))->toBe([$a['e0']->public_id])
        ->and(Att::visibleAlerts($s, $s['users']['todos']))->toBe([$a['e0']->public_id, $a['e2']->public_id])
        ->and(Att::visibleAlerts($s, $s['users']['p']))->toBe([])
        ->and(Att::visibleAlerts($s, $s['users']['tutor0']))->toBe([]);
});

test('CA-ACAD-189 INV-001: con dos centros equivalentes, el tutor y la tutora de uno no alcanzan marcas ni alertas del otro', function (): void {
    $a = familyWorld('att-iso-a');
    $b = familyWorld('att-iso-b');

    $markIds = fn (array $s): array => array_map(fn ($m) => $m->public_id, array_values($s['marks']));
    $visibleA = familyVisible($a, $a['users']['todos'], AttendanceMark::class);
    $visibleB = familyVisible($b, $b['users']['todos'], AttendanceMark::class);

    expect($visibleA)->toEqualCanonicalizing($markIds($a))
        ->and($visibleB)->toEqualCanonicalizing($markIds($b))
        ->and(array_intersect($visibleA, $visibleB))->toBe([])
        ->and(familyVisible($a, $a['users']['tutor0'], AttendanceMark::class))->toBe([$a['marks']['e0daily']->public_id, $a['marks']['e0mat']->public_id])
        ->and(Att::visibleAlerts($a, $a['users']['todos']))->toBe([$a['alerts']['e0']->public_id, $a['alerts']['e2']->public_id]);
});
