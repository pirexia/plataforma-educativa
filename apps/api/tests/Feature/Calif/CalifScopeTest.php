<?php

use App\Models\User;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-a T2), permisos.md §3.1, RN-CALIF-26, RN-CALIF-34, RN-CALIF-35, CA-CALIF-014, CA-CALIF-015,
// CA-CALIF-023, ADR-044 §4.2, ADR-063 §5.2, REQ-FAM-UNIT-002, INV-001, INV-002, INV-015: resolutores `clase`, `grupo` y
// `unidad_familiar`, listado y detalle a nivel de `ScopedQuery` (los endpoints y su 404 son de T3).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** ¿Alcanza `$user` esta fila concreta? (camino del detalle) */
function califSatisfies(array $s, User $user, object $model, string $permission = 'calificacion.leer'): bool
{
    [$resource] = explode('.', $permission);

    return Calif::as($s, fn (): bool => app(ScopedQuery::class)->satisfies($model, $resource, app(PermissionResolver::class)->decide($user, $permission), $user), $user);
}

/** @param  array<string, Model>  $rows  @return list<string> */
function califIds(array $rows, string ...$keys): array
{
    return array_map(static fn (string $k): string => $rows[$k]->public_id, $keys);
}

test('CA-CALIF-014 RN-CALIF-34 RN-CALIF-35: clase alcanza solo sus pares (grupo, asignatura), en listado, detalle y escritura', function (): void {
    $s = Calif::world('calif-scope-clase');
    $grades = Calif::grades($s);
    ['p' => $p, 'q' => $q, 'r' => $r] = $s['users'];

    expect(Calif::visible($s, $p, Grade::class))->toBe(califIds($grades, 'e0mat', 'e1mat'))
        ->and(Calif::visible($s, $q, Grade::class))->toBe(califIds($grades, 'e0len'))
        ->and(Calif::visible($s, $r, Grade::class))->toBe(califIds($grades, 'e2mat'))
        ->and(Calif::visible($s, $p, Grade::class, 'calificacion.actualizar'))->toBe(califIds($grades, 'e0mat', 'e1mat'))
        ->and(califSatisfies($s, $p, $grades['e0mat']))->toBeTrue()
        ->and(califSatisfies($s, $p, $grades['e0len']))->toBeFalse()
        ->and(califSatisfies($s, $p, $grades['e2mat']))->toBeFalse();
});

test('CA-CALIF-015 RN-CALIF-35 RN-ACAD-98: el tutor con grupo ve todas las asignaturas y la evaluación de su grupo y nada de otros', function (): void {
    $s = Calif::world('calif-scope-grupo');
    $grades = Calif::grades($s);
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['calificacion.leer' => 'grupo', 'evaluacion.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();

    expect(Calif::visible($s, $tutor, Grade::class))->toBe(califIds($grades, 'e0mat', 'e0len', 'e1mat'))
        ->and(Calif::visible($s, $tutor, GroupEvaluation::class, 'evaluacion.leer'))->toBe(califIds($s['evaluations'], 'A'))
        ->and(califSatisfies($s, $tutor, $grades['e2mat']))->toBeFalse()
        ->and(califSatisfies($s, $tutor, $s['evaluations']['B'], 'evaluacion.leer'))->toBeFalse()
        ->and(califSatisfies($s, $tutor, $s['evaluations']['A'], 'evaluacion.leer'))->toBeTrue();

    $componentA = Calif::component($s, 'A', 'len', $s['enrollments'][0]);
    Calif::component($s, 'B', 'mat', $s['enrollments'][2]);

    expect(Calif::visible($s, $tutor, GradingComponent::class))->toBe([$componentA->public_id])
        ->and(Calif::visible($s, $tutor, ComponentGrade::class))->toHaveCount(1);
});

test('RN-CALIF-35 ADR-044 §4.2: sin asignación docente, clase y grupo no alcanzan nada (deniega por defecto)', function (): void {
    $s = Calif::world('calif-scope-none');
    Calif::grades($s);
    $user = Alum::userWithScopes($s['tenant'], $s['admin'], 'sinasignacion', ['calificacion.leer' => 'clase', 'evaluacion.leer' => 'grupo']);
    $group = Alum::userWithScopes($s['tenant'], $s['admin'], 'singrupo', ['calificacion.leer' => 'grupo']);

    expect(Calif::visible($s, $user, Grade::class))->toBe([])
        ->and(Calif::visible($s, $group, Grade::class))->toBe([])
        ->and(Calif::visible($s, $user, GroupEvaluation::class, 'evaluacion.leer'))->toBe([]);
});

test('RN-CALIF-26 REQ-FAM-UNIT-002: unidad_familiar solo alcanza lo publicado de su alumno; sin publicar, de otro alumno o con el vínculo revocado, nada', function (): void {
    $s = Calif::world('calif-scope-uf');
    $grades = Calif::grades($s);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor0', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');
    $close = fn (string $key, bool $published): bool => Calif::as($s, fn (): bool => $s['evaluations'][$key]->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id,
        'published_at' => $published ? now() : null, 'published_by' => $published ? $s['admin']->id : null,
    ])->save());

    // Abierta, y cerrada sin publicar: como si no existiera.
    expect(Calif::visible($s, $tutor, Grade::class))->toBe([]);
    $close('A', false);
    expect(Calif::visible($s, $tutor, Grade::class))->toBe([])
        ->and(califSatisfies($s, $tutor, $grades['e0mat']))->toBeFalse();

    $close('A', true);
    $close('B', true);
    expect(Calif::visible($s, $tutor, Grade::class))->toBe(califIds($grades, 'e0mat', 'e0len'))
        ->and(califSatisfies($s, $tutor, $grades['e0mat']))->toBeTrue()
        ->and(califSatisfies($s, $tutor, $grades['e1mat']))->toBeFalse()
        ->and(califSatisfies($s, $tutor, $grades['e2mat']))->toBeFalse();

    Tt::send($s['tenant'], $s['admin'], 'POST', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertSuccessful();

    expect(Calif::visible($s, $tutor, Grade::class))->toBe([]);
});

test('CA-CALIF-023 INV-001: dos centros con datos equivalentes; ningún ámbito de uno alcanza filas del otro y las siete tablas quedan acotadas', function (): void {
    $a = Calif::world('calif-iso-a');
    $gradesA = Calif::grades($a);
    $b = Calif::world('calif-iso-b');
    $gradesB = Calif::grades($b);
    $componentA = Calif::component($a, 'A', 'mat', $a['enrollments'][0]);
    $componentB = Calif::component($b, 'A', 'mat', $b['enrollments'][0]);
    Calif::as($a, fn () => GroupEvaluationTransition::create(Calif::transitionBody($a, 'publicacion')));
    Calif::as($b, fn () => GroupEvaluationTransition::create(Calif::transitionBody($b, 'publicacion')));

    expect(Calif::visible($a, $a['users']['p'], Grade::class))->toBe(califIds($gradesA, 'e0mat', 'e1mat'))
        ->and(califSatisfies($a, $a['users']['p'], $gradesB['e0mat']))->toBeFalse()
        ->and(Calif::visible($a, $a['admin'], Grade::class))->toBe(califIds($gradesA, 'e0mat', 'e0len', 'e1mat', 'e2mat'))
        ->and(Calif::visible($a, $a['admin'], GroupEvaluation::class, 'evaluacion.leer'))->toBe(califIds($a['evaluations'], 'A', 'B'))
        // 1.16-b: elementos (y sus notas, que heredan su alcance) por `clase`.
        ->and(Calif::visible($a, $a['users']['p'], GradingComponent::class))->toBe([$componentA->public_id])
        ->and(Calif::visible($a, $a['users']['p'], ComponentGrade::class))->toHaveCount(1)
        ->and(Calif::visible($a, $a['users']['q'], GradingComponent::class))->toBe([])
        ->and(Calif::visible($a, $a['users']['q'], ComponentGrade::class))->toBe([])
        ->and(Calif::visible($a, $a['users']['r'], ComponentGrade::class))->toBe([])
        ->and(califSatisfies($a, $a['users']['p'], $componentB))->toBeFalse();

    foreach (['evaluation_periods' => 1, 'grading_scale_assignments' => 1, 'group_evaluations' => 2, 'grades' => 4, 'grading_components' => 1, 'component_grades' => 1, 'group_evaluation_transitions' => 1] as $table => $expected) {
        expect(Calif::as($a, fn (): int => DB::table($table)->count()))->toBe($expected, $table)
            ->and(Calif::as($a, fn (): int => DB::table($table)->where('tenant_id', $b['tenant']->id)->count()))->toBe(0, $table);

        // RLS: ni una escritura directa alcanza las filas del otro centro (las transiciones son de solo anexar).
        if ($table === 'group_evaluation_transitions') {
            continue;
        }

        expect(Calif::as($a, fn (): int => DB::table($table)->where('tenant_id', $b['tenant']->id)->update(['updated_at' => now()])))->toBe(0, $table);
    }
});
