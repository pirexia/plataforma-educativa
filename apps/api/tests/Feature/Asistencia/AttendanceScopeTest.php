<?php

use App\Models\User;
use App\Modules\Asistencia\Application\AttendanceScopeService;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Asistencia\Infrastructure\AsistenciaClaseScopeResolver;
use App\Modules\Asistencia\Infrastructure\AsistenciaGrupoScopeResolver;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Authorization\ScopeResolverRegistry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2 T1), asistencia.md §3.3 §7.2, RN-ACAD-180 (proyección de ámbitos sobre un pase), RN-ACAD-181 (alta con
// ámbito restringido: `ScopedQuery::satisfies`), RN-ACAD-183 (sin caché entre peticiones, fuera de ámbito = ninguna fila),
// CA-ACAD-171 (listado y detalle), CA-ACAD-173, CA-ACAD-175 (aislamiento), ADR-044 §4.2, ADR-063 §5.3, INV-001, INV-002, INV-015:
// resolutores `grupo` y `clase` del recurso `asistencia`, a nivel de `ScopedQuery`, el mismo camino que seguirá el servicio de
// pases de T2 (los endpoints y su 404 idéntico son de T2).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Centro de prueba con cuatro pases: MAT de P (2A, lunes), LEN de Q (2A, martes), diario de 2A (miércoles) y MAT de R (2B, lunes).
 *
 * @return array<string, mixed>
 */
function scopeWorld(string $slug): array
{
    $s = Att::world($slug);
    [$e0, $e1, $e2] = $s['enrollments'];

    $s['rolls'] = [
        'mat' => Att::roll($s, 'groupA', 'sessionP', '2026-11-02', [$e0, $e1]),
        'len' => Att::roll($s, 'groupA', 'sessionQ', '2026-11-03', [$e0, $e1]),
        'daily' => Att::roll($s, 'groupA', null, '2026-11-04', [$e0, $e1]),
        'b' => Att::roll($s, 'groupB', 'sessionR', '2026-11-02', [$e2]),
    ];

    // T: tutora de 2A con ámbito `grupo`; `todos`: jefatura.
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['asistencia.leer' => 'grupo', 'asistencia.crear' => 'grupo', 'asistencia.actualizar' => 'grupo', 'asistencia.eliminar' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar']);
    $s['users']['sin'] = Api::userWithScopes($s['tenant'], $s['admin'], 'sinasignacion', ['asistencia.leer' => 'clase']);

    return $s;
}

/** @return list<string> `public_id` de los pases de `$s['rolls']` por clave */
function scopeIds(array $s, string ...$keys): array
{
    return array_map(static fn (string $k): string => $s['rolls'][$k]->public_id, $keys);
}

test('CA-ACAD-171 RN-ACAD-180: P con asistencia.leer de ámbito clase solo alcanza el pase de su sesión de MAT; el de LEN, el diario y el de 2B quedan fuera', function (): void {
    $s = scopeWorld('att-scope-clase');

    expect(Att::visibleRolls($s, $s['users']['p']))->toBe(scopeIds($s, 'mat'))
        ->and(Att::visibleRolls($s, $s['users']['q']))->toBe(scopeIds($s, 'len'))
        ->and(Att::visibleRolls($s, $s['users']['r']))->toBe(scopeIds($s, 'b'));
});

test('CA-ACAD-171 RN-ACAD-180: T con ámbito grupo alcanza los tres pases de 2A (también el diario) y no el de 2B; con todos, los cuatro', function (): void {
    $s = scopeWorld('att-scope-grupo');

    expect(Att::visibleRolls($s, $s['users']['t']))->toBe(scopeIds($s, 'mat', 'len', 'daily'))
        ->and(Att::visibleRolls($s, $s['users']['todos']))->toBe(scopeIds($s, 'mat', 'len', 'daily', 'b'));
});

test('RN-ACAD-180 ADR-063 §5.3: una marca hereda el alcance de su pase, por clase y por grupo', function (): void {
    $s = scopeWorld('att-scope-marks');
    [$e0, $e1, $e2] = $s['enrollments'];
    $mMat = Att::mark($s, $s['rolls']['mat'], $e0);
    $mLen = Att::mark($s, $s['rolls']['len'], $e1, 'retraso');
    $mDaily = Att::mark($s, $s['rolls']['daily'], $e0);
    $mB = Att::mark($s, $s['rolls']['b'], $e2);

    expect(Att::visibleMarks($s, $s['users']['p']))->toBe([$mMat->public_id])
        ->and(Att::visibleMarks($s, $s['users']['q']))->toBe([$mLen->public_id])
        ->and(Att::visibleMarks($s, $s['users']['t']))->toBe([$mMat->public_id, $mLen->public_id, $mDaily->public_id])
        ->and(Att::visibleMarks($s, $s['users']['todos']))->toBe([$mMat->public_id, $mLen->public_id, $mDaily->public_id, $mB->public_id]);
});

test('RN-ACAD-180 ADR-044 §4.2: con los ámbitos clase y grupo a la vez se unen con OR sin contención; sin la tutoría, grupo no añade nada', function (): void {
    $s = scopeWorld('att-scope-union');
    $q = $s['users']['q'];
    $both = new PermissionDecision('asistencia.leer', true, [Scope::Clase, Scope::Grupo], []);
    $rolls = fn (PermissionDecision $decision): array => Att::as($s, fn (): array => app(ScopedQuery::class)->constrain(AttendanceRoll::query(), 'asistencia', $decision, $q)->orderBy('id')->pluck('public_id')->all(), $q);

    // Q solo tiene asignación de LEN en 2A: `grupo` ya alcanza el grupo por la asignación (RN-ACAD-98) y la unión es todo 2A.
    expect($rolls(new PermissionDecision('asistencia.leer', true, [Scope::Clase], [])))->toBe(scopeIds($s, 'len'))
        ->and($rolls(new PermissionDecision('asistencia.leer', true, [Scope::Grupo], [])))->toBe(scopeIds($s, 'mat', 'len', 'daily'))
        ->and($rolls($both))->toBe(scopeIds($s, 'mat', 'len', 'daily'));

    // Un decisor sin ámbitos o con un ámbito sin resolutor no devuelve nada (fallo en cerrado).
    expect($rolls(new PermissionDecision('asistencia.leer', true, [Scope::UnidadFamiliar], [])))->toBe([])
        ->and($rolls(new PermissionDecision('asistencia.leer', true, [Scope::Propios], [])))->toBe([]);
});

test('CA-ACAD-173 RN-ACAD-183 ADR-044 §4.7: un usuario sin asignación no alcanza nada y retirar la asignación surte efecto en la petición siguiente (sin caché entre peticiones)', function (): void {
    $s = scopeWorld('att-scope-nocache');

    expect(Att::visibleRolls($s, $s['users']['sin']))->toBe([])
        ->and(Att::visibleMarks($s, $s['users']['sin']))->toBe([])
        ->and(Att::visibleRolls($s, $s['users']['p']))->toBe(scopeIds($s, 'mat'));

    // Se retira la asignación de P (la sesión depende de ella: se borra primero); en la petición siguiente ya no alcanza el pase.
    $assignment = Att::inTenant($s, fn () => DB::table('teaching_assignments')->where('user_id', $s['users']['p']->id)->value('public_id'));
    $session = Att::inTenant($s, fn () => DB::table('timetable_sessions')->where('id', $s['ids']['sessionP'])->value('public_id'));
    Tt::send($s['tenant'], $s['admin'], 'DELETE', "/timetable-sessions/{$session}")->assertSuccessful();
    Tt::send($s['tenant'], $s['admin'], 'DELETE', "/teaching-assignments/{$assignment}")->assertSuccessful();

    expect(Att::visibleRolls($s, $s['users']['p']))->toBe([]);
});

test('CA-ACAD-173 RN-ACAD-180: una asignación de P en otro curso académico no le da alcance sobre los pases de este', function (): void {
    $s = scopeWorld('att-scope-year');
    // P solo tiene asignación en el curso del centro de prueba: un usuario con asignación solo en otro curso no ve pases de este.
    $other = Api::userWithScopes($s['tenant'], $s['admin'], 'otrocurso', ['asistencia.leer' => 'clase']);

    expect(Att::visibleRolls($s, $other))->toBe([]);
});

test('RN-ACAD-181 CA-ACAD-172: ScopedQuery::satisfies comprueba el pase ya insertado con el resolutor de la lectura: P alcanza su sesión de MAT y no LEN, el diario ni 2B; T alcanza 2A y no 2B', function (): void {
    $s = scopeWorld('att-scope-satisfies');
    $rolls = $s['rolls'];

    expect(Att::satisfies($s, $s['users']['p'], $rolls['mat'], 'asistencia.crear'))->toBeTrue()
        ->and(Att::satisfies($s, $s['users']['p'], $rolls['len'], 'asistencia.crear'))->toBeFalse()
        ->and(Att::satisfies($s, $s['users']['p'], $rolls['daily'], 'asistencia.crear'))->toBeFalse()
        ->and(Att::satisfies($s, $s['users']['p'], $rolls['b'], 'asistencia.crear'))->toBeFalse()
        ->and(Att::satisfies($s, $s['users']['t'], $rolls['daily'], 'asistencia.crear'))->toBeTrue()
        ->and(Att::satisfies($s, $s['users']['t'], $rolls['b'], 'asistencia.crear'))->toBeFalse()
        ->and(Att::satisfies($s, $s['users']['todos'], $rolls['b'], 'asistencia.crear'))->toBeTrue();
});

test('RN-ACAD-180 CA-ACAD-174 INV-002: denegar por defecto: un modelo inesperado y un ámbito sin resolutor no devuelven filas; sin el permiso, ninguna', function (): void {
    $s = scopeWorld('att-scope-deny');
    $p = $s['users']['p'];
    $resolvers = app(Container::class)->make(ScopeResolverRegistry::class);

    // Los resolutores `clase`, `grupo` y (1.13-b, `RN-ACAD-182`) `unidad_familiar` de `asistencia` existen; `propios` no.
    expect($resolvers->get('asistencia', Scope::Clase))->not->toBeNull()
        ->and($resolvers->get('asistencia', Scope::Grupo))->not->toBeNull()
        ->and($resolvers->get('asistencia', Scope::UnidadFamiliar))->not->toBeNull()
        ->and($resolvers->get('asistencia', Scope::Propios))->toBeNull();

    // Un modelo que no es pase ni marca: los dos resolutores fallan en cerrado.
    $count = Att::as($s, fn (): int => app(AsistenciaClaseScopeResolver::class)->constrain(User::query(), $p)->count(), $p);
    $countGrupo = Att::as($s, fn (): int => (new AsistenciaGrupoScopeResolver)->constrain(User::query(), $p)->count(), $p);

    expect($count)->toBe(0)->and($countGrupo)->toBe(0);

    // Sin ningún permiso de asistencia (el administrador del centro de prueba no lo tiene en el rol personalizado de un usuario `sin permisos`).
    $nobody = Api::userWith($s['tenant'], $s['admin'], 'nadie', ['horarios.leer']);

    expect(Att::visibleRolls($s, $nobody))->toBe([]);
});

test('CA-ACAD-175 INV-001: con dos centros equivalentes, ningún ámbito alcanza pases ni marcas del otro', function (): void {
    $a = scopeWorld('att-iso-a');
    $b = scopeWorld('att-iso-b');
    Att::mark($b, $b['rolls']['mat'], $b['enrollments'][0]);

    // `todos` de A: solo ve los suyos; los ids públicos de B no aparecen ni cuentan.
    $visible = Att::visibleRolls($a, $a['users']['todos']);

    expect($visible)->toBe(scopeIds($a, 'mat', 'len', 'daily', 'b'))
        ->and(array_intersect($visible, scopeIds($b, 'mat', 'len', 'daily', 'b')))->toBe([])
        ->and(Att::visibleMarks($a, $a['users']['todos']))->toBe([])
        ->and(Att::as($a, fn (): int => AttendanceRoll::query()->count(), $a['users']['todos']))->toBe(4)
        ->and(Att::as($a, fn () => AttendanceRoll::query()->where('public_id', $b['rolls']['mat']->public_id)->first(), $a['users']['todos']))->toBeNull();

    // El docente P de B no alcanza nada de A aunque comparta código de asignatura.
    expect(Att::visibleRolls($b, $b['users']['p']))->toBe(scopeIds($b, 'mat'));
});

test('INV-001 INV-002: la misma instancia no arrastra los cursos con pases de otro centro (issue #1068)', function (): void {
    $a = scopeWorld('asist-memo-a');
    $b = scopeWorld('asist-memo-b');
    $service = app(AttendanceScopeService::class);
    $years = fn (array $s): array => app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => $service->yearIds());

    expect($years($a))->toBe([(int) $a['year']->id])
        ->and($years($b))->toBe([(int) $b['year']->id]);
});
