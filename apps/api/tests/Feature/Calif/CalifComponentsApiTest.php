<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Application\CalifDecimal;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-b T1), api.md §3 y §3.1; RN-CALIF-40 a -45; funcional.md §14.2 (P1 a P3, P5, P7, P8);
// CA-CALIF-030 a -033, -035 (elementos), -045 a -047; INV-001, INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> mundo con `public_id` de evaluaciones y matrículas; la MAT con escala propia de un decimal. */
function califComponentsWorld(string $slug, int $decimals = 1): array
{
    $s = Calif::world($slug);
    $s['evaluation'] = ['A' => $s['evaluations']['A']->public_id, 'B' => $s['evaluations']['B']->public_id];
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $s['mat'] = $s['api']['subject'];

    if ($decimals !== 2) {
        $s['oneDecimal'] = Scales::create($s['tenant'], $s['admin'], Scales::numeric($s['year']->public_id, ['code' => 'NUM1', 'decimals' => $decimals]))['public_id'];
        Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['mat'], 'grading_scale' => $s['oneDecimal']]))->assertCreated();
    }

    return $s;
}

function califClassPath(array $s, string $resource, ?string $subject = null, string $evaluation = 'A'): string
{
    return "/group-evaluations/{$s['evaluation'][$evaluation]}/subjects/".($subject ?? $s['mat'])."/{$resource}";
}

/** @param  list<int>  $weights */
function califSetComponents(array $s, array $weights, ?object $user = null, ?string $subject = null): TestResponse
{
    $components = array_map(static fn (int $w, int $i): array => ['name' => "Prueba {$i}", 'weight' => $w], $weights, array_keys($weights));

    return Calif::send($s, 'PUT', califClassPath($s, 'components', $subject), ['components' => $components], $user);
}

/**
 * @param  list<string>  $components
 * @param  list<string|int|null>  $values
 */
function califSetNotes(array $s, array $components, string $enrollment, array $values, ?object $user = null): TestResponse
{
    $grades = array_map(static fn (string $c, $v): array => ['component' => $c, 'enrollment' => $enrollment, 'value' => $v], $components, $values);

    return Calif::send($s, 'PUT', califClassPath($s, 'component-grades'), ['grades' => $grades], $user);
}

/** La celda MAT de la matrícula en la rejilla. */
function califCell(array $s, string $enrollment, ?object $user = null): array
{
    $rows = Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/grades?subject={$s['mat']}", [], $user)->assertOk()->json('data.enrollments');

    return collect($rows)->firstWhere('enrollment', $enrollment)['grades'][0];
}

test('CA-CALIF-030 CA-CALIF-033 RN-CALIF-43 RN-CALIF-44 INV-003: la media propuesta se calcula al leer, falta una nota y es null, y la calificación guardada convive con ella', function (): void {
    $s = califComponentsWorld('calif-comp-mean');
    [$e0, $e1] = $s['matricula'];
    $p = $s['users']['p'];

    $ids = califSetComponents($s, [40, 40, 20], $p)->assertOk()->assertJsonPath('data.components.2.position', 3)->json('data.components.*.public_id');
    califSetNotes($s, $ids, $e0, [6, '7', 9], $p)->assertOk()
        ->assertJsonPath('data.rows.0.enrollment', $e0)->assertJsonPath('data.rows.0.grades.0.value', '6.0')
        ->assertJsonPath('data.rows.0.calculated_value', '7.0');
    califSetNotes($s, [$ids[0], $ids[1]], $e1, [6, 7], $p)->assertOk()->assertJsonPath('data.rows.0.calculated_value', null);

    expect(califCell($s, $e0, $p)['calculated_value'])->toBe('7.0')
        ->and(califCell($s, $e1, $p)['calculated_value'])->toBeNull();

    Calif::send($s, 'GET', califClassPath($s, 'components'), [], $p)->assertOk()
        ->assertJsonPath('data.components.0.weight', 40)
        ->assertJsonPath('data.scale.decimals', 1)
        ->assertJsonCount(2, 'data.rows');

    // CA-CALIF-033: el docente guarda otra nota; la representación conserva ambas.
    $grade = Calif::send($s, 'PUT', califClassPath($s, 'grades'), ['grades' => [['enrollment' => $e0, 'value' => '8']]], $p)->assertOk()->json('data.grades.0.public_id');
    $cell = califCell($s, $e0, $p);

    expect($cell['value'])->toBe('8.0')->and($cell['calculated_value'])->toBe('7.0')
        ->and(Calif::send($s, 'GET', "/grades/{$grade}", [], $p)->assertOk()->json('calculated_value'))->toBe('7.0')
        ->and(Scales::audit($s['tenant'], 'grading_component', 'created')->count())->toBe(3)
        ->and(Scales::audit($s['tenant'], 'component_grade', 'created')->count())->toBe(5);
});

test('CA-CALIF-032 RN-CALIF-43 funcional.md §14.2 P5: mitad hacia arriba en enteros, idéntico en cien ejecuciones', function (): void {
    $terms = [['hundredths' => 600, 'weight' => 5], ['hundredths' => 700, 'weight' => 95]];
    $results = [];

    for ($i = 0; $i < 100; $i++) {
        $results[] = CalifDecimal::format(CalifDecimal::weightedMean($terms, 1), 1);
    }

    expect(array_unique($results))->toBe(['7.0'])
        // 6,95 exacto con dos decimales, y justo por debajo de la mitad.
        ->and(CalifDecimal::weightedMean($terms, 2))->toBe(695)
        ->and(CalifDecimal::weightedMean([['hundredths' => 694, 'weight' => 100]], 1))->toBe(690)
        ->and(CalifDecimal::weightedMean([['hundredths' => 650, 'weight' => 100]], 0))->toBe(700)
        ->and(CalifDecimal::weightedMean([['hundredths' => 649, 'weight' => 100]], 0))->toBe(600)
        ->and(CalifDecimal::weightedMean([['hundredths' => -650, 'weight' => 100]], 0))->toBe(-600);
});

test('CA-CALIF-031 RN-CALIF-40 RN-CALIF-41 RN-CALIF-42 RN-CALIF-45 INV-010: validaciones del conjunto y de las notas, todo o nada, y el borrado arrastra las notas', function (): void {
    $s = califComponentsWorld('calif-comp-invalid');
    [$e0, , $e2] = $s['matricula'];
    $p = $s['users']['p'];
    $path = califClassPath($s, 'components');
    $code = fn (array $body, string $field): ?string => Calif::send($s, 'PUT', $path, $body, $p)->assertStatus(422)->json('errors')[$field][0]['code'] ?? null;

    expect($code([], 'components'))->toBe('calif.validation.components_required')
        ->and($code(['components' => array_fill(0, 31, ['name' => 'a', 'weight' => 1])], 'components'))->toBe('calif.validation.too_many_items')
        ->and($code(['components' => [['name' => 'a', 'weight' => 99]]], 'components'))->toBe('calif.validation.weights_must_sum_100')
        ->and($code(['components' => [['name' => ' ', 'weight' => 100]]], 'components.0.name'))->toBe('calif.validation.name_invalid')
        ->and($code(['components' => [['name' => str_repeat('a', 121), 'weight' => 100]]], 'components.0.name'))->toBe('calif.validation.name_invalid')
        ->and($code(['components' => [['name' => 'a', 'weight' => '100']]], 'components.0.weight'))->toBe('calif.validation.weight_invalid')
        ->and($code(['components' => [['name' => 'a', 'weight' => 101]]], 'components.0.weight'))->toBe('calif.validation.weight_invalid')
        ->and($code(['components' => [['public_id' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ', 'name' => 'a', 'weight' => 100]]], 'components.0.public_id'))->toBe('calif.validation.component_not_in_class')
        ->and(Tt::count($s['tenant'], 'grading_components', false))->toBe(0);

    [$a, $b] = califSetComponents($s, [50, 50], $p)->assertOk()->json('data.components.*.public_id');
    $notes = fn (array $items, string $field): ?string => Calif::send($s, 'PUT', califClassPath($s, 'component-grades'), ['grades' => $items], $p)->assertStatus(422)->json('errors')[$field][0]['code'] ?? null;
    $ok = ['component' => $a, 'enrollment' => $e0, 'value' => '7'];

    expect($notes([$ok, ['component' => $b, 'enrollment' => $e0, 'value' => '10.5']], 'grades.1.value'))->toBe('calif.validation.value_out_of_range')
        ->and($notes([$ok, ['component' => $b, 'enrollment' => $e0, 'value' => '7.12']], 'grades.1.value'))->toBe('calif.validation.decimal_precision_exceeded')
        ->and($notes([$ok, ['component' => $b, 'enrollment' => $e2, 'value' => '7']], 'grades.1.enrollment'))->toBe('calif.validation.enrollment_not_in_group')
        ->and($notes([$ok, ['component' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ', 'enrollment' => $e0, 'value' => '7']], 'grades.1.component'))->toBe('calif.validation.component_not_in_class')
        ->and($notes([$ok, $ok], 'grades.1.enrollment'))->toBe('calif.validation.duplicate_enrollment')
        ->and($notes(array_fill(0, 1001, $ok), 'grades'))->toBe('calif.validation.too_many_items')
        ->and(Tt::count($s['tenant'], 'component_grades', false))->toBe(0);

    califSetNotes($s, [$a, $b], $e0, ['5', '6'], $p)->assertOk();
    $total = Scales::auditCount($s['tenant']);
    califSetNotes($s, [$a], $e0, ['5'], $p)->assertOk();
    Calif::send($s, 'PUT', $path, ['components' => [['public_id' => $a, 'name' => 'Prueba 0', 'weight' => 50], ['public_id' => $b, 'name' => 'Prueba 1', 'weight' => 50]]], $p)->assertOk();
    expect(Scales::auditCount($s['tenant']))->toBe($total);

    // `value: null` borra la nota; lo no enviado no se toca.
    califSetNotes($s, [$a], $e0, [null], $p)->assertOk()->assertJsonPath('data.rows.0.grades.0.value', null)->assertJsonCount(1, 'data.rows.0.grades');
    $row = collect(Calif::send($s, 'GET', $path, [], $p)->assertOk()->json('data.rows'))->firstWhere('enrollment', $e0);
    expect(collect($row['grades'])->pluck('value')->all())->toBe([null, '6.0']);

    // Retirar `b` del conjunto borra sus notas.
    Calif::send($s, 'PUT', $path, ['components' => [['public_id' => $a, 'name' => 'Única', 'weight' => 100]]], $p)->assertOk()->assertJsonCount(1, 'data.components');

    expect(Tt::count($s['tenant'], 'grading_components'))->toBe(1)
        ->and(Tt::count($s['tenant'], 'component_grades'))->toBe(0)
        ->and(Tt::count($s['tenant'], 'component_grades', false))->toBe(2);

    // Lista vacía válida (P2).
    Calif::send($s, 'PUT', $path, ['components' => []], $p)->assertOk()->assertJsonCount(0, 'data.components');
    expect(Tt::count($s['tenant'], 'grading_components'))->toBe(0);
});

test('CA-CALIF-031 RN-CALIF-40: con escala cualitativa no hay elementos; la lista vacía sí se admite', function (): void {
    $s = califComponentsWorld('calif-comp-qualitative', 2);
    $qualitative = Scales::create($s['tenant'], $s['admin'], Scales::qualitative($s['year']->public_id))['public_id'];
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['mat'], 'grading_scale' => $qualitative]))->assertCreated();

    califSetComponents($s, [100])->assertStatus(422)->assertJsonPath('errors.components.0.code', 'calif.validation.components_not_applicable');
    califSetComponents($s, [])->assertOk();
});

test('CA-CALIF-035 RN-CALIF-22: en una evaluación cerrada no se escriben elementos ni notas de elemento', function (): void {
    $s = califComponentsWorld('calif-comp-closed');
    [$e0] = $s['matricula'];
    $ids = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill(['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id])->save());

    califSetComponents($s, [50, 50])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.evaluation_closed');
    califSetNotes($s, $ids, $e0, ['7'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.evaluation_closed');
    Calif::send($s, 'GET', califClassPath($s, 'components'))->assertOk();

    expect(Tt::count($s['tenant'], 'component_grades', false))->toBe(0);
});

test('CA-CALIF-045 funcional.md §14.2 P1 P2: con otra escala vigente la media es null y no se escribe; vaciar el conjunto desbloquea', function (): void {
    $s = califComponentsWorld('calif-comp-scale', 2);
    [$e0] = $s['matricula'];
    $ids = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, $ids, $e0, ['7'])->assertOk()->assertJsonPath('data.rows.0.calculated_value', '7.00');

    $other = Scales::create($s['tenant'], $s['admin'], Scales::numeric($s['year']->public_id, ['code' => 'NUM1', 'decimals' => 1]))['public_id'];
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['mat'], 'grading_scale' => $other]))->assertCreated();

    expect(califCell($s, $e0)['calculated_value'])->toBeNull();
    califSetComponents($s, [100])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');
    califSetNotes($s, $ids, $e0, ['8'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');

    califSetComponents($s, [])->assertOk();
    $new = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, $new, $e0, ['8.5'])->assertOk()->assertJsonPath('data.rows.0.calculated_value', '8.5');
});

test('funcional.md §14.2 P1: sin notas de elemento, el conjunto adopta la escala vigente', function (): void {
    $s = califComponentsWorld('calif-comp-adopt', 2);
    [$e0] = $s['matricula'];
    [$id] = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    $other = Scales::create($s['tenant'], $s['admin'], Scales::numeric($s['year']->public_id, ['code' => 'NUM1', 'decimals' => 1]))['public_id'];
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['mat'], 'grading_scale' => $other]))->assertCreated();

    califSetNotes($s, [$id], $e0, ['8'])->assertStatus(409);
    Calif::send($s, 'PUT', califClassPath($s, 'components'), ['components' => [['public_id' => $id, 'name' => 'Prueba 0', 'weight' => 100]]])->assertOk();
    califSetNotes($s, [$id], $e0, ['8.5'])->assertOk()->assertJsonPath('data.rows.0.calculated_value', '8.5');
});

test('CA-CALIF-046 funcional.md §14.2 P3: con solo notas de elemento, ni anular la matrícula, ni retirar la asignatura, ni cambiar la escala', function (): void {
    $s = califComponentsWorld('calif-comp-veto', 2);
    [$e0] = $s['matricula'];
    $ids = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, $ids, $e0, ['7'])->assertOk();
    // Sin asignaciones docentes, para que solo decida el veto.
    Calif::as($s, fn () => DB::table('teaching_assignments')->update(['deleted_at' => now()]));
    $dependents = fn (TestResponse $r): array => $r->assertStatus(409)->json('errors.dependents.0.params.dependents');

    $thrown = null;

    try {
        Calif::as($s, fn () => app(EnrollmentService::class)->annul($s['admin'], $e0));
    } catch (ApiException $e) {
        $thrown = $e;
    }

    expect($thrown?->status)->toBe(409)
        ->and($thrown->errors['dependents'][0]['params']['dependents'])->toBe(['grades'])
        ->and($dependents(Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/subjects", ['subjects' => [$s['len']]])))->toBe(['grades'])
        ->and($dependents(Tt::send($s['tenant'], $s['admin'], 'DELETE', "/subjects/{$s['api']['subject']}")))->toContain('grades')
        ->and($dependents(Tt::send($s['tenant'], $s['admin'], 'DELETE', "/grading-scales/{$s['scale']}")))->toContain('grades');

    $second = Scales::create($s['tenant'], $s['admin'], Scales::numeric($s['year']->public_id, ['code' => 'NUM1', 'decimals' => 1]))['public_id'];
    Calif::send($s, 'PATCH', "/grading-scale-assignments/{$s['assignment']->public_id}", ['grading_scale' => $second])
        ->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');
    Calif::send($s, 'DELETE', "/grading-scale-assignments/{$s['assignment']->public_id}")->assertStatus(409);

    expect(Tt::count($s['tenant'], 'component_grades'))->toBe(1);
});

test('CA-CALIF-047 INV-002: el docente ajeno y el tutor legal reciben 404 sin lectura auditada; el tutor de grupo lee y no escribe', function (): void {
    $s = califComponentsWorld('calif-comp-denied');
    [$e0] = $s['matricula'];
    $ids = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, $ids, $e0, ['7'])->assertOk();
    $path = califClassPath($s, 'components');

    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $family = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $family, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();

    $missing = Calif::send($s, 'GET', '/group-evaluations/01ZZZZZZZZZZZZZZZZZZZZZZZZ/subjects/'.$s['mat'].'/components', [], $s['users']['p'])->assertNotFound()->json('detail');

    foreach ([$s['users']['q'], $s['users']['r'], $family] as $user) {
        expect(Calif::send($s, 'GET', $path, [], $user)->assertNotFound()->json('detail'))->toBe($missing);
    }

    foreach ([$s['users']['q'], $s['users']['r']] as $user) {
        califSetComponents($s, [100], $user)->assertNotFound();
        califSetNotes($s, $ids, $e0, ['1'], $user)->assertNotFound();
    }

    // Sin el permiso de escritura: 403.
    califSetComponents($s, [100], $family)->assertForbidden();
    expect(Scales::audit($s['tenant'], 'group_evaluation', 'read')->count())->toBe(0);

    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['calificacion.leer' => 'grupo']);
    $writer = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutorb', ['calificacion.leer' => 'grupo', 'calificacion.actualizar' => 'clase']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id, $writer->public_id]])->assertOk();

    $rows = Calif::send($s, 'GET', $path, [], $tutor)->assertOk()->json('data.rows');
    expect(collect($rows)->firstWhere('enrollment', $e0)['grades'][0]['value'])->toBe('7.0');
    califSetComponents($s, [100], $tutor)->assertForbidden();
    califSetComponents($s, [100], $writer)->assertNotFound();
    califSetNotes($s, $ids, $e0, ['1'], $writer)->assertNotFound();

    $reads = Scales::audit($s['tenant'], 'group_evaluation', 'read');
    expect($reads->count())->toBe(1)->and(json_encode($reads))->not->toContain('"7.0')->toContain('gestion');
});

test('CA-CALIF-047 REQ-FAM-UNIT-002 funcional.md §14.2 P7: la familia no recibe calculated_value en la rejilla ni en el detalle', function (): void {
    $s = califComponentsWorld('calif-comp-family');
    [$e0] = $s['matricula'];
    $ids = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, $ids, $e0, ['7'])->assertOk();
    $grade = Calif::send($s, 'PUT', califClassPath($s, 'grades'), ['grades' => [['enrollment' => $e0, 'value' => '7']]])->assertOk()->json('data.grades.0.public_id');
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id, 'published_at' => now(), 'published_by' => $s['admin']->id,
    ])->save());

    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $family = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $family, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();

    expect(califCell($s, $e0, $family))->toHaveKey('value')->not->toHaveKey('calculated_value')
        ->and(Calif::send($s, 'GET', "/grades/{$grade}", [], $family)->assertOk()->json())->not->toHaveKey('calculated_value')
        ->and(califCell($s, $e0))->toHaveKey('calculated_value');
});

test('#996 INV-003: PUT component-grades solo devuelve las celdas enviadas; calculated_value sale de todas', function (): void {
    $s = califComponentsWorld('calif-comp-sent');
    [$e0] = $s['matricula'];
    [$a, $b] = califSetComponents($s, [60, 40])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, [$a, $b], $e0, ['7', '9'])->assertOk();

    $row = califSetNotes($s, [$b], $e0, ['8'])->assertOk()->json('data.rows.0');

    expect($row['grades'])->toBe([['component' => $b, 'value' => '8.0']])
        ->and($row['calculated_value'])->toBe('7.4');
});

test('INV-001: los endpoints de elementos de otro centro responden 404 y no escriben nada', function (): void {
    $s = califComponentsWorld('calif-comp-iso-a');
    $other = califComponentsWorld('calif-comp-iso-b');
    [$e0] = $s['matricula'];
    [$a] = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    $path = fn (string $resource): string => califClassPath($s, $resource);

    Calif::send($other, 'GET', $path('components'))->assertNotFound();
    Calif::send($other, 'PUT', $path('components'), ['components' => []])->assertNotFound();
    Calif::send($other, 'PUT', $path('component-grades'), ['grades' => [['component' => $a, 'enrollment' => $e0, 'value' => '5']]])->assertNotFound();

    expect(Calif::send($s, 'GET', $path('components'))->assertOk()->json('data.components.*.public_id'))->toBe([$a])
        ->and(Calif::as($s, fn (): int => DB::table('component_grades')->count()))->toBe(0);
});

test('#978: una clave desconocida en un elemento o en su nota es 422 y no escribe ni borra', function (): void {
    $s = califComponentsWorld('calif-comp-unknown');
    [$e0] = $s['matricula'];
    [$a] = califSetComponents($s, [100])->assertOk()->json('data.components.*.public_id');
    califSetNotes($s, [$a], $e0, ['7'])->assertOk();
    $error = fn (string $resource, array $body, string $field): ?string => Calif::send($s, 'PUT', califClassPath($s, $resource), $body)->assertStatus(422)->json('errors')[$field][0]['code'] ?? null;

    expect($error('component-grades', ['grades' => [['component' => $a, 'enrollment' => $e0, 'valeu' => '9']]], 'grades.0.valeu'))->toBe('calif.validation.unknown_field')
        ->and($error('components', ['components' => [['publicid' => $a, 'name' => 'Prueba', 'weight' => 100]]], 'components.0.publicid'))->toBe('calif.validation.unknown_field')
        ->and(Tt::count($s['tenant'], 'component_grades', false))->toBe(1);
});
