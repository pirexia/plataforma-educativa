<?php

use App\Models\ModuleSubscription;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-a T3b), api.md §2 (endpoints 11 a 15), §8; RN-CALIF-05, -06, -08, -22, -26, -30 a -36;
// CA-CALIF-005, -011 a -019, -021 a -024; INV-001, INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> mundo con evaluaciones A y B, sin calificaciones, y `public_id` de evaluaciones y matrículas */
function califGradesWorld(string $slug): array
{
    $s = Calif::world($slug);
    $s['evaluation'] = ['A' => $s['evaluations']['A']->public_id, 'B' => $s['evaluations']['B']->public_id];
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $s['mat'] = $s['api']['subject'];

    return $s;
}

function califPut(array $s, string $evaluation, string $subject, array $grades, ?object $user = null)
{
    return Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation'][$evaluation]}/subjects/{$subject}/grades", ['grades' => $grades], $user);
}

function califCode($response, string $field): ?string
{
    return $response->json('errors')[$field][0]['code'] ?? null;
}

function califCloseYear(array $s): void
{
    Calif::as($s, fn (): int => DB::table('academic_years')->where('id', $s['year']->id)->update(['status' => 'cerrado']));
}

function califReads(array $s, string $type): int
{
    return Scales::audit($s['tenant'], $type, 'read')->count();
}

test('CA-CALIF-011 CA-CALIF-018 RN-CALIF-06 RN-CALIF-33 INV-003: el docente guarda su clase; auditoría con el valor y sin el comentario; repetir no escribe ni audita', function (): void {
    $s = califGradesWorld('calif-grades-put');
    [$e0, $e1] = $s['matricula'];
    $body = [['enrollment' => $e0, 'value' => '7.5', 'comment' => 'Comentario reservado'], ['enrollment' => $e1, 'value' => 4]];

    $first = califPut($s, 'A', $s['mat'], $body, $s['users']['p'])->assertOk()
        ->assertJsonPath('data.subject', $s['mat'])->assertJsonPath('data.grades.0.value', '7.50')
        ->assertJsonPath('data.grades.0.is_passing', true)->assertJsonPath('data.grades.0.status', 'provisional')
        ->assertJsonPath('data.grades.0.comment', 'Comentario reservado')->assertJsonPath('data.grades.1.value', '4.00')
        ->assertJsonPath('data.grades.1.is_passing', false);

    $created = Scales::audit($s['tenant'], 'grade', 'created');
    expect($created)->toHaveCount(2)->and(json_encode($created))->toContain('7.50')->not->toContain('Comentario reservado');
    $total = Scales::auditCount($s['tenant']);

    $second = califPut($s, 'A', $s['mat'], $body, $s['users']['p'])->assertOk();
    expect($second->json('data.grades'))->toBe($first->json('data.grades'))
        ->and(Scales::auditCount($s['tenant']))->toBe($total)
        ->and(Tt::count($s['tenant'], 'grades', false))->toBe(2)
        ->and(califReads($s, 'group_evaluation'))->toBe(0);

    // Cambio de un solo elemento, comentario sin valor y borrado (valor y comentario nulos).
    califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '8']], $s['users']['p'])->assertOk()->assertJsonPath('data.grades.0.comment', null);
    califPut($s, 'A', $s['mat'], [['enrollment' => $e1, 'comment' => 'Solo comentario']], $s['users']['p'])->assertOk()->assertJsonPath('data.grades.0.value', null);
    califPut($s, 'A', $s['mat'], [['enrollment' => $e1, 'value' => null, 'comment' => null]], $s['users']['p'])->assertOk()->assertJsonPath('data.grades.0.public_id', null);

    expect(Tt::count($s['tenant'], 'grades'))->toBe(1)
        ->and(Scales::audit($s['tenant'], 'grade', 'updated')->count())->toBe(2)
        ->and(Scales::audit($s['tenant'], 'grade', 'deleted')->count())->toBe(1);
});

test('CA-CALIF-012 CA-CALIF-013 RN-CALIF-05 RN-CALIF-34: otra asignatura u otro grupo es 404 con el cuerpo de un inexistente, también para el tutor, y nada se escribe', function (): void {
    $s = califGradesWorld('calif-grades-scope');
    [$e0, , $e2] = $s['matricula'];
    $p = $s['users']['p'];
    $body = [['enrollment' => $e0, 'value' => '7']];

    $missing = Calif::send($s, 'PUT', '/group-evaluations/01ZZZZZZZZZZZZZZZZZZZZZZZZ/subjects/'.$s['mat'].'/grades', ['grades' => $body], $p)->assertNotFound()->json('detail');

    foreach ([['A', $s['len']], ['B', $s['mat']]] as [$evaluation, $subject]) {
        expect(califPut($s, $evaluation, $subject, $body, $p)->assertNotFound()->json('detail'))->toBe($missing);
        // El cuerpo no se llega a leer: basura también es 404.
        califPut($s, $evaluation, $subject, [['enrollment' => 'x', 'value' => 'x']], $p)->assertNotFound();
    }

    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$p->public_id]])->assertOk();
    califPut($s, 'A', $s['len'], $body, $p)->assertNotFound();
    califPut($s, 'B', $s['mat'], [['enrollment' => $e2, 'value' => '7']], $p)->assertNotFound();

    expect(Tt::count($s['tenant'], 'grades', false))->toBe(0);
});

test('CA-CALIF-016 CA-CALIF-017 RN-CALIF-30 RN-CALIF-31 RN-CALIF-32: todo o nada, con el código en el elemento afectado', function (): void {
    $s = califGradesWorld('calif-grades-invalid');
    [$e0, $e1, $e2] = $s['matricula'];
    $p = $s['users']['p'];
    $ok = ['enrollment' => $e0, 'value' => '7'];

    foreach ([
        [['enrollment' => $e1, 'value' => '10.5'], 'value', 'calif.validation.value_out_of_range'],
        [['enrollment' => $e1, 'value' => '-1'], 'value', 'calif.validation.value_out_of_range'],
        [['enrollment' => $e1, 'value' => 'siete'], 'value', 'calif.validation.value_out_of_range'],
        [['enrollment' => $e1, 'value' => '7.123'], 'value', 'calif.validation.decimal_precision_exceeded'],
        [['enrollment' => $e1, 'scale_value' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'scale_value', 'calif.validation.not_applicable_to_scale_type'],
        [['enrollment' => $e1, 'value' => '7', 'comment' => ''], 'comment', 'calif.validation.comment_invalid'],
        [['enrollment' => $e1, 'value' => '7', 'comment' => str_repeat('a', 2001)], 'comment', 'calif.validation.comment_invalid'],
        [['enrollment' => $e2, 'value' => '7'], 'enrollment', 'calif.validation.enrollment_not_in_group'],
        [['enrollment' => $e0, 'value' => '6'], 'enrollment', 'calif.validation.duplicate_enrollment'],
    ] as [$item, $field, $code]) {
        expect(califCode(califPut($s, 'A', $s['mat'], [$ok, $item], $p)->assertStatus(422), "grades.1.{$field}"))->toBe($code);
    }

    califPut($s, 'A', $s['mat'], array_fill(0, 101, $ok), $p)->assertStatus(422)->assertJsonPath('errors.grades.0.code', 'calif.validation.too_many_items');
    Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['A']}/subjects/{$s['mat']}/grades", [], $p)->assertStatus(422)->assertJsonPath('errors.grades.0.code', 'calif.validation.grades_required');
    // Asignatura que el grupo B no cursa, con ámbito `todos`.
    califPut($s, 'B', $s['len'], [['enrollment' => $e2, 'value' => '7']])->assertStatus(422)->assertJsonPath('errors.subject.0.code', 'calif.validation.subject_not_in_group');

    expect(Tt::count($s['tenant'], 'grades', false))->toBe(0);
});

test('RN-CALIF-31 RN-CALIF-36 CA-CALIF-005 CA-CALIF-019: la escala propia de la asignatura gana; cualitativa y mixta traen valor, etiqueta e is_passing; sin escala 409', function (): void {
    $s = califGradesWorld('calif-grades-scales');
    [$e0] = $s['matricula'];

    $post = fn (array $body): string => Scales::create($s['tenant'], $s['admin'], $body)['public_id'];
    $mixed = $post(Scales::mixed($s['year']->public_id));
    $qualitative = $post(Scales::qualitative($s['year']->public_id));
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['mat'], 'grading_scale' => $mixed]))->assertCreated();
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['len'], 'grading_scale' => $qualitative]))->assertCreated();

    califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '7.5']])->assertOk()
        ->assertJsonPath('data.grades.0.value', '7.5')->assertJsonPath('data.grades.0.label', 'Notable')->assertJsonPath('data.grades.0.is_passing', true);
    expect(califCode(califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '7.55']])->assertStatus(422), 'grades.0.value'))->toBe('calif.validation.decimal_precision_exceeded');

    $detail = Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}")->assertOk();
    $subjects = collect($detail->json('subjects'))->keyBy('public_id');
    expect($subjects[$s['mat']]['grading_scale']['public_id'])->toBe($mixed)->and($subjects[$s['len']]['grading_scale']['scale_type'])->toBe('cualitativa');
    $insufficient = $subjects[$s['len']]['grading_scale']['values'][0]['public_id'];

    califPut($s, 'A', $s['len'], [['enrollment' => $e0, 'scale_value' => $insufficient]])->assertOk()
        ->assertJsonPath('data.grades.0.scale_value', $insufficient)->assertJsonPath('data.grades.0.value', null)
        ->assertJsonPath('data.grades.0.label', 'Insuficiente')->assertJsonPath('data.grades.0.is_passing', false);
    expect(califCode(califPut($s, 'A', $s['len'], [['enrollment' => $e0, 'value' => '5']])->assertStatus(422), 'grades.0.value'))->toBe('calif.validation.not_applicable_to_scale_type');
    expect(califCode(califPut($s, 'A', $s['len'], [['enrollment' => $e0, 'scale_value' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ']])->assertStatus(422), 'grades.0.scale_value'))->toBe('calif.validation.value_not_in_scale');

    // Sin asignación de etapa ni de asignatura.
    Calif::as($s, fn (): int => DB::table('grading_scale_assignments')->update(['deleted_at' => now()]));
    califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '7']])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_not_assigned');
});

test('CA-CALIF-022 RN-CALIF-22: en evaluación cerrada 409 evaluation_closed; en curso cerrado 409 academic-year-closed', function (): void {
    $s = califGradesWorld('calif-grades-closed');
    [$e0] = $s['matricula'];
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill(['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id])->save());

    califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '7']])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.evaluation_closed');

    califCloseYear($s);
    califPut($s, 'B', $s['mat'], [])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
});

test('CA-CALIF-014 CA-CALIF-015 CA-CALIF-024 RN-CALIF-08 RN-CALIF-35: rejilla y detalle por ámbito, con una fila read por consulta y ninguna en los 404', function (): void {
    $s = califGradesWorld('calif-grades-read');
    $grades = Calif::grades($s);
    [$e0, $e1] = $s['matricula'];
    $grid = "/group-evaluations/{$s['evaluation']['A']}/grades";

    $all = Calif::send($s, 'GET', $grid)->assertOk()->assertJsonCount(2, 'data.subjects')->assertJsonCount(2, 'data.enrollments')
        ->assertJsonPath('data.group_evaluation', $s['evaluation']['A']);
    expect(collect($all->json('data.enrollments'))->pluck('enrollment')->all())->toEqualCanonicalizing([$e0, $e1])
        ->and($all->json('data.enrollments.0.student_name'))->toContain('Alumno')
        ->and($all->json('data.enrollments.0.grades'))->toHaveCount(2)
        ->and(califReads($s, 'group_evaluation'))->toBe(1);

    // Docente de MAT: solo su asignatura; el filtro de una ajena no devuelve nada.
    $mine = Calif::send($s, 'GET', $grid, [], $s['users']['p'])->assertOk()->assertJsonCount(1, 'data.subjects');
    expect($mine->json('data.subjects.0.public_id'))->toBe($s['mat']);
    Calif::send($s, 'GET', "{$grid}?subject={$s['len']}", [], $s['users']['p'])->assertOk()->assertJsonCount(0, 'data.subjects')->assertJsonCount(0, 'data.enrollments');
    Calif::send($s, 'GET', "{$grid}?subject={$s['len']}")->assertOk()->assertJsonCount(1, 'data.subjects');

    Calif::send($s, 'GET', "/grades/{$grades['e0mat']->public_id}", [], $s['users']['p'])->assertOk()
        ->assertJsonPath('value', '7.50')->assertJsonPath('enrollment', $e0)->assertJsonPath('subject', $s['mat'])
        ->assertJsonPath('grading_scale', $s['scale'])->assertJsonPath('status', 'provisional');
    expect(califReads($s, 'grade'))->toBe(1);
    $reads = califReads($s, 'group_evaluation');

    Calif::send($s, 'GET', "/grades/{$grades['e0len']->public_id}", [], $s['users']['p'])->assertNotFound();
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}/grades", [], $s['users']['p'])->assertNotFound();
    Calif::send($s, 'GET', '/grades/01ZZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    expect(califReads($s, 'grade'))->toBe(1)->and(califReads($s, 'group_evaluation'))->toBe($reads)
        ->and(json_encode(Scales::audit($s['tenant'], 'grade', 'read')))->not->toContain('7.50');

    // Tutor de grupo (`grupo`): todo lo de su grupo y nada de otro.
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['calificacion.leer' => 'grupo', 'evaluacion.leer' => 'grupo']);
    Calif::send($s, 'GET', $grid, [], $tutor)->assertNotFound();
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Calif::send($s, 'GET', $grid, [], $tutor)->assertOk()->assertJsonCount(2, 'data.subjects');
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}/grades", [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', "/grades/{$grades['e2mat']->public_id}", [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', '/group-evaluations', [], $tutor)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $s['evaluation']['A']);
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}", [], $tutor)->assertNotFound();
});

test('RN-CALIF-26 RN-CALIF-35 REQ-FAM-UNIT-002: la familia ve solo lo publicado de su alumno', function (): void {
    $s = califGradesWorld('calif-grades-family');
    $grades = Calif::grades($s);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia0', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    $grid = "/group-evaluations/{$s['evaluation']['A']}/grades";

    Calif::send($s, 'GET', $grid, [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', "/grades/{$grades['e0mat']->public_id}", [], $tutor)->assertNotFound();

    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id, 'published_at' => now(), 'published_by' => $s['admin']->id,
    ])->save());

    Calif::send($s, 'GET', $grid, [], $tutor)->assertOk()->assertJsonCount(1, 'data.enrollments')
        ->assertJsonPath('data.enrollments.0.enrollment', $s['matricula'][0])->assertJsonPath('data.enrollments.0.grades.0.status', 'definitiva');
    Calif::send($s, 'GET', "/grades/{$grades['e0mat']->public_id}", [], $tutor)->assertOk();
    Calif::send($s, 'GET', "/grades/{$grades['e1mat']->public_id}", [], $tutor)->assertNotFound();
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}/grades", [], $tutor)->assertNotFound();
});

test('api.md §2 §6 CA-CALIF-021 RN-CURSO-33: listado con filtros y curso cerrado 404 sin curso_historico.leer en listado y detalle', function (): void {
    $s = califGradesWorld('calif-grades-list');
    $grades = Calif::grades($s);
    $teacher = Alum::userWithScopes($s['tenant'], $s['admin'], 'lector', ['calificacion.leer' => 'todos', 'evaluacion.leer' => 'todos']);

    Calif::send($s, 'GET', '/group-evaluations')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
    Calif::send($s, 'GET', "/group-evaluations?group={$s['groupB']}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.group', $s['groupB']);
    Calif::send($s, 'GET', "/group-evaluations?evaluation_period={$s['period']->public_id}&status=abierta&published=false")->assertOk()->assertJsonCount(2, 'data');
    Calif::send($s, 'GET', '/group-evaluations?published=true')->assertOk()->assertJsonCount(0, 'data');
    Calif::send($s, 'GET', '/group-evaluations?status=cerrada')->assertOk()->assertJsonCount(0, 'data');

    califCloseYear($s);
    $year = $s['year']->public_id;

    foreach (["/group-evaluations?academic_year={$year}", "/group-evaluations/{$s['evaluation']['A']}", "/group-evaluations/{$s['evaluation']['A']}/grades", "/grades/{$grades['e0mat']->public_id}"] as $path) {
        Calif::send($s, 'GET', $path, [], $teacher)->assertNotFound();
        Calif::send($s, 'GET', $path)->assertOk();
    }
});

test('INV-001 INV-002 RMOD-009: otro centro, sin permiso y módulo no contratado', function (): void {
    $a = califGradesWorld('calif-grades-iso-a');
    $grades = Calif::grades($a);
    $b = califGradesWorld('calif-grades-iso-b');
    Calif::grades($b);

    Calif::send($b, 'GET', "/group-evaluations/{$a['evaluation']['A']}")->assertNotFound();
    Calif::send($b, 'GET', "/group-evaluations/{$a['evaluation']['A']}/grades")->assertNotFound();
    Calif::send($b, 'GET', "/grades/{$grades['e0mat']->public_id}")->assertNotFound();
    Calif::send($b, 'PUT', "/group-evaluations/{$a['evaluation']['A']}/subjects/{$a['mat']}/grades", ['grades' => []])->assertNotFound();
    califPut($b, 'A', $b['mat'], [['enrollment' => $a['matricula'][0], 'value' => '7']])->assertStatus(422);
    Calif::send($b, 'GET', '/group-evaluations')->assertOk()->assertJsonCount(2, 'data');

    $nobody = Alum::userWithScopes($b['tenant'], $b['admin'], 'nadie', ['alumno.leer' => 'todos']);
    foreach (['/group-evaluations', "/group-evaluations/{$b['evaluation']['A']}", "/group-evaluations/{$b['evaluation']['A']}/grades", '/grades/01ZZZZZZZZZZZZZZZZZZZZZZZZ'] as $path) {
        Calif::send($b, 'GET', $path, [], $nobody)->assertForbidden();
    }
    califPut($b, 'A', $b['mat'], [], $nobody)->assertForbidden();

    app(TenantContext::class)->runFor($b['tenant']->id, function (): void {
        ModuleSubscription::on('pgsql_platform')->where('module_code', 'calif')->update(['enabled' => false]);
        Cache::forget('modules:calif:enabled');
    });
    app()->forgetScopedInstances();
    Calif::send($b, 'GET', '/group-evaluations')->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
});

test('RN-CALIF-35 (2026-12-22): con evaluacion.leer en clase el docente lista y abre las evaluaciones de sus clases; las ajenas son 404', function (): void {
    $s = califGradesWorld('calif-eval-clase');
    $teacher = Alum::userWithScopes($s['tenant'], $s['admin'], 'docenteclase', ['evaluacion.leer' => 'clase']);
    Calif::send($s, 'GET', '/group-evaluations', [], $teacher)->assertOk()->assertJsonCount(0, 'data');
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}", [], $teacher)->assertNotFound();

    Tt::postAssignment($s['tenant'], $s['admin'], $teacher, $s['groupB'], $s['api']['subject'])->assertCreated();

    Calif::send($s, 'GET', '/group-evaluations', [], $teacher)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $s['evaluation']['B']);
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}", [], $teacher)->assertOk()->assertJsonCount(1, 'subjects');
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}", [], $teacher)->assertNotFound();
});

test('RN-CALIF-08 ADR-035: la finalidad de la lectura distingue al personal de la familia', function (): void {
    $s = califGradesWorld('calif-read-purpose');
    $grades = Calif::grades($s);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia1', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id, 'published_at' => now(), 'published_by' => $s['admin']->id,
    ])->save());
    $purposes = fn (string $type): array => Scales::audit($s['tenant'], $type, 'read')
        ->map(static fn ($row): string => $row->context['purpose'])->sort()->values()->all();

    foreach ([$tutor, $s['users']['p']] as $user) {
        Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/grades", [], $user)->assertOk();
        Calif::send($s, 'GET', "/grades/{$grades['e0mat']->public_id}", [], $user)->assertOk();
    }

    expect($purposes('group_evaluation'))->toBe(['consulta_familiar', 'gestion'])
        ->and($purposes('grade'))->toBe(['consulta_familiar', 'gestion']);
});

test('RN-CALIF-08 RPERM-007 ADR-035: una rejilla leída a la vez como docente y como tutor legal deja una fila con las dos finalidades y sus recuentos', function (): void {
    $s = califGradesWorld('calif-read-mixed');
    Calif::grades($s);
    $multi = Fam::userWithRoles($s['tenant'], $s['admin'], 'multi', [
        'docente' => ['calificacion.leer' => ['allow', 'clase']],
        'familia' => ['calificacion.leer' => ['allow', 'unidad_familiar'], 'familia.leer' => ['allow', 'unidad_familiar'], 'vinculo_tutor.leer' => ['allow', 'unidad_familiar']],
    ]);
    Tt::postAssignment($s['tenant'], $s['admin'], $multi, $s['api']['group'], $s['mat'])->assertCreated();
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $multi, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id, 'published_at' => now(), 'published_by' => $s['admin']->id,
    ])->save());

    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/grades", [], $multi)->assertOk();

    $rows = Scales::audit($s['tenant'], 'group_evaluation', 'read');

    // Como docente de MAT ve MAT de los dos alumnos; LEN de su hijo solo como familia.
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->context['purpose'])->toBe('mixta')
        ->and($rows->first()->context['purposes'])->toEqualCanonicalizing(['gestion' => 2, 'consulta_familiar' => 1])
        ->and($rows->first()->context['purposes']['gestion'])->toBe(2)
        ->and($rows->first()->context['purposes']['consulta_familiar'])->toBe(1)
        ->and($rows->first()->context['entries'])->toBe(3);
});

test('#978 RN-CALIF-33: una clave mal escrita es 422 y no borra la nota', function (): void {
    $s = califGradesWorld('calif-grades-978');
    [$e0] = $s['matricula'];
    califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'value' => '7']], $s['users']['p'])->assertOk();

    $response = califPut($s, 'A', $s['mat'], [['enrollment' => $e0, 'valor' => '8']], $s['users']['p'])->assertUnprocessable();

    expect(califCode($response, 'grades.0.valor'))->toBe('calif.validation.unknown_field')
        ->and(Tt::count($s['tenant'], 'grades', false))->toBe(1);
});
