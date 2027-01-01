<?php

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-b T2), api.md §3 y §3.1; RN-CALIF-07, -09, -23 a -25, -28; funcional.md §14.2 (P4, P6, P8 a P11);
// CA-CALIF-034, -035, -037, -040, -041, -044, -048; INV-001, INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> mundo con evaluaciones A y B abiertas y sin calificaciones; 2A tiene 2 × 2 = 4 celdas */
function califTransitionsWorld(string $slug): array
{
    $s = Calif::world($slug);
    $s['evaluation'] = ['A' => $s['evaluations']['A']->public_id, 'B' => $s['evaluations']['B']->public_id];
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $s['mat'] = $s['api']['subject'];

    return $s;
}

function califTransition(array $s, string $evaluation, string $action, array $body = [], ?object $user = null): TestResponse
{
    return Calif::send($s, 'POST', "/group-evaluations/{$s['evaluation'][$evaluation]}/{$action}", $body, $user);
}

function califTransitionRows(array $s): array
{
    return Calif::as($s, fn (): array => DB::table('group_evaluation_transitions')->orderBy('id')->get()->all());
}

/** Tutora de 2A con `evaluacion.aprobar` y `.leer` solo en `grupo`, que además imparte LEN en 2B (`RN-CALIF-09`). */
function califTutor(array $s): object
{
    $tutor = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['evaluacion.aprobar' => 'grupo', 'evaluacion.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/subjects", ['subjects' => [$s['mat'], $s['len']]])->assertOk();
    Tt::postAssignment($s['tenant'], $s['admin'], $tutor, $s['groupB'], $s['len'])->assertCreated();

    return $tutor;
}

test('CA-CALIF-034 RN-CALIF-23 funcional.md §14.2 P6 INV-003: cerrar con pendientes exige confirmación; un comentario solo cuenta como pendiente; queda la transición', function (): void {
    $s = califTransitionsWorld('calif-trans-close');
    [$e0, $e1] = $s['matricula'];
    $put = fn (string $subject, array $grades) => Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['A']}/subjects/{$subject}/grades", ['grades' => $grades])->assertOk();
    $put($s['mat'], [['enrollment' => $e0, 'value' => '7'], ['enrollment' => $e1, 'comment' => 'Solo comentario']]);

    $blocked = califTransition($s, 'A', 'closure')->assertStatus(409);
    expect($blocked->json('errors.conflict.0.code'))->toBe('calif.conflict.missing_grades')
        ->and($blocked->json('errors.conflict.0.params'))->toBe(['missing' => 3]);
    califTransition($s, 'A', 'closure', ['confirm_missing' => false])->assertStatus(409);
    califTransition($s, 'A', 'closure', ['confirm_missing' => 'si'])->assertStatus(422);
    expect(califTransitionRows($s))->toBe([]);

    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk()
        ->assertJsonPath('public_id', $s['evaluation']['A'])->assertJsonPath('status', 'cerrada')->assertJsonPath('published_at', null)
        ->assertJsonCount(2, 'subjects');

    $rows = califTransitionRows($s);
    $evaluation = Api::row($s['tenant'], 'group_evaluations', $s['evaluation']['A']);
    expect($rows)->toHaveCount(1)->and($rows[0]->kind)->toBe('cierre')->and((int) $rows[0]->missing_grades)->toBe(3)
        ->and((int) $rows[0]->actor_id)->toBe((int) $s['admin']->id)->and($rows[0]->occurred_at)->not->toBeNull()
        ->and((int) $evaluation->closed_by)->toBe((int) $s['admin']->id)
        ->and(Scales::audit($s['tenant'], 'group_evaluation_transition', 'created'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'group_evaluation', 'updated'))->toHaveCount(1);

    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.already_closed');
    expect(califTransitionRows($s))->toHaveCount(1);
});

test('CA-CALIF-034 RN-CALIF-23: sin pendientes se cierra sin confirmación y la transición anota cero', function (): void {
    $s = califTransitionsWorld('calif-trans-full');
    Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['B']}/subjects/{$s['mat']}/grades", ['grades' => [['enrollment' => $s['matricula'][2], 'value' => '6']]])->assertOk();

    califTransition($s, 'B', 'closure')->assertOk()->assertJsonPath('status', 'cerrada');

    expect((int) califTransitionRows($s)[0]->missing_grades)->toBe(0);
});

test('CA-CALIF-035 RN-CALIF-22: en una evaluación cerrada no se guardan calificaciones, elementos ni notas de elemento', function (): void {
    $s = califTransitionsWorld('calif-trans-closed');
    $component = Calif::component($s, 'A', 'mat', $s['enrollments'][0])->public_id;
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    $base = "/group-evaluations/{$s['evaluation']['A']}/subjects/{$s['mat']}";
    $e0 = $s['matricula'][0];

    foreach ([
        ['grades', ['grades' => [['enrollment' => $e0, 'value' => '9']]]],
        ['components', ['components' => [['name' => 'Otra', 'weight' => 100]]]],
        ['component-grades', ['grades' => [['component' => $component, 'enrollment' => $e0, 'value' => '9']]]],
    ] as [$resource, $body]) {
        Calif::send($s, 'PUT', "{$base}/{$resource}", $body, $s['users']['p'])->assertStatus(409)
            ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.evaluation_closed');
    }

    expect(Tt::count($s['tenant'], 'grades', false))->toBe(0)->and(Tt::count($s['tenant'], 'grading_components'))->toBe(1);
});

test('CA-CALIF-037 RN-CALIF-24: publicar exige cerrada, fija published_at y repetirlo no escribe', function (): void {
    $s = califTransitionsWorld('calif-trans-publish');

    califTransition($s, 'A', 'publication')->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.not_closed');
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    $published = califTransition($s, 'A', 'publication')->assertOk()->assertJsonPath('status', 'cerrada')->json('published_at');
    expect($published)->not->toBeNull();

    $audits = Scales::audit($s['tenant'], 'group_evaluation')->count();
    califTransition($s, 'A', 'publication')->assertOk()->assertJsonPath('published_at', $published);

    expect(array_column(califTransitionRows($s), 'kind'))->toBe(['cierre', 'publicacion'])
        ->and(Scales::audit($s['tenant'], 'group_evaluation')->count())->toBe($audits);
});

test('CA-CALIF-040 RN-CALIF-07 RN-CALIF-25 RN-CALIF-26 funcional.md §14.2 P10: reabrir lo publicado retira la publicación con dos filas, la familia deja de verlo y el motivo no llega a la auditoría', function (): void {
    $s = califTransitionsWorld('calif-trans-reopen');
    $grades = Calif::grades($s);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $family = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia0', ['calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $family, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    $own = "/grades/{$grades['e0mat']->public_id}";

    califTransition($s, 'A', 'reopening', ['reason' => 'Error'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.not_closed');
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    Calif::send($s, 'GET', $own, [], $family)->assertNotFound();
    califTransition($s, 'A', 'publication')->assertOk();
    Calif::send($s, 'GET', $own, [], $family)->assertOk();

    foreach ([[], ['reason' => ''], ['reason' => '   ']] as $body) {
        califTransition($s, 'A', 'reopening', $body)->assertStatus(422)->assertJsonPath('errors.reason.0.code', 'calif.validation.reason_required');
    }

    califTransition($s, 'A', 'reopening', ['reason' => str_repeat('a', 501)])->assertStatus(422)->assertJsonPath('errors.reason.0.code', 'calif.validation.reason_invalid');

    califTransition($s, 'A', 'reopening', ['reason' => 'Motivo reservado de la reapertura'])->assertOk()
        ->assertJsonPath('status', 'abierta')->assertJsonPath('published_at', null)->assertJsonPath('closed_at', null);
    Calif::send($s, 'GET', $own, [], $family)->assertNotFound();

    $rows = califTransitionRows($s);
    expect(array_column($rows, 'kind'))->toBe(['cierre', 'publicacion', 'reapertura', 'retirada_publicacion'])
        ->and($rows[2]->reason)->toBe('Motivo reservado de la reapertura')->and($rows[3]->reason)->toBeNull();

    $logs = Calif::as($s, fn (): string => (string) json_encode(DB::table('audit_logs')->get()->all()));
    expect($logs)->not->toContain('Motivo reservado');
});

test('CA-CALIF-044 RN-CALIF-09 INV-002: con solo grupo se cierra y reabre lo tutorizado; lo impartido es 404 como inexistente, se sigue leyendo y nada cambia', function (): void {
    $s = califTransitionsWorld('calif-trans-tutor');
    $tutor = califTutor($s);
    $missing = Calif::send($s, 'POST', '/group-evaluations/01ZZZZZZZZZZZZZZZZZZZZZZZZ/closure', [], $tutor)->assertNotFound()->json('detail');

    expect(califTransition($s, 'B', 'closure', ['confirm_missing' => true], $tutor)->assertNotFound()->json('detail'))->toBe($missing);
    // El cuerpo no se llega a leer.
    califTransition($s, 'B', 'closure', ['confirm_missing' => 'x'], $tutor)->assertNotFound();
    expect(califTransitionRows($s))->toBe([]);

    califTransition($s, 'A', 'closure', ['confirm_missing' => true], $tutor)->assertOk();
    califTransition($s, 'B', 'closure', ['confirm_missing' => true])->assertOk();
    expect(califTransition($s, 'B', 'reopening', ['reason' => 'No'], $tutor)->assertNotFound()->json('detail'))->toBe($missing);
    expect(califTransitionRows($s))->toHaveCount(2);

    foreach (['A', 'B'] as $key) {
        Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation'][$key]}", [], $tutor)->assertOk();
    }

    califTransition($s, 'A', 'reopening', ['reason' => 'Corrección'], $tutor)->assertOk();
    // Publicar no admite `grupo`: sin el permiso, `403`.
    califTransition($s, 'A', 'publication', [], $tutor)->assertForbidden();
});

test('RN-CALIF-09 INV-001 INV-002: sin permiso es 403 y la evaluación de otro centro es 404, sin filas nuevas', function (): void {
    $s = califTransitionsWorld('calif-trans-deny');
    $other = califTransitionsWorld('calif-trans-deny-b');

    foreach (['closure', 'reopening', 'publication'] as $action) {
        califTransition($s, 'A', $action, [], $s['users']['p'])->assertForbidden();
        Calif::send($s, 'POST', "/group-evaluations/{$other['evaluation']['A']}/{$action}", ['reason' => 'x', 'confirm_missing' => true])->assertNotFound();
    }

    $period = Calif::as($other, fn (): string => $other['period']->public_id);
    Calif::send($s, 'POST', "/evaluation-periods/{$period}/publication")->assertNotFound();
    Calif::send($s, 'GET', "/group-evaluations/{$other['evaluation']['A']}/transitions")->assertNotFound();

    expect(califTransitionRows($s))->toBe([])->and(califTransitionRows($other))->toBe([]);
});

test('RN-CALIF-01: en un curso cerrado las transiciones son 409 y no escriben', function (): void {
    $s = califTransitionsWorld('calif-trans-year');
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    Calif::as($s, fn (): int => DB::table('academic_years')->where('id', $s['year']->id)->update(['status' => 'cerrado']));
    $period = $s['period']->public_id;

    califTransition($s, 'A', 'reopening', ['reason' => 'x'])->assertStatus(409);
    califTransition($s, 'A', 'publication')->assertStatus(409);
    califTransition($s, 'B', 'closure', ['confirm_missing' => true])->assertStatus(409);
    Calif::send($s, 'POST', "/evaluation-periods/{$period}/publication")->assertStatus(409);

    expect(califTransitionRows($s))->toHaveCount(1);
});

test('CA-CALIF-048 RN-CALIF-24: publicar en bloque cuenta publicadas, ya publicadas y abiertas; repetirlo no escribe', function (): void {
    $s = califTransitionsWorld('calif-trans-bulk');
    $groupId = (int) Api::row($s['tenant'], 'groups', $s['group2'])->id;
    $s['evaluation']['C'] = Calif::as($s, fn (): string => GroupEvaluation::create([
        'academic_year_id' => $s['year']->id, 'evaluation_period_id' => $s['period']->id, 'group_id' => $groupId,
    ])->public_id);

    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    califTransition($s, 'B', 'closure', ['confirm_missing' => true])->assertOk();
    califTransition($s, 'B', 'publication')->assertOk();
    $path = "/evaluation-periods/{$s['period']->public_id}/publication";

    expect(Calif::send($s, 'POST', $path)->assertOk()->json())->toBe(['published' => 1, 'already_published' => 1, 'still_open' => 1, 'not_validated' => 0]);
    $rows = count(califTransitionRows($s));
    $audits = Scales::audit($s['tenant'], 'group_evaluation')->count();

    expect(Calif::send($s, 'POST', $path)->assertOk()->json())->toBe(['published' => 0, 'already_published' => 2, 'still_open' => 1, 'not_validated' => 0])
        ->and(count(califTransitionRows($s)))->toBe($rows)
        ->and(Scales::audit($s['tenant'], 'group_evaluation')->count())->toBe($audits);

    Calif::send($s, 'POST', $path, [], $s['users']['p'])->assertForbidden();
});

test('funcional.md §14.2 P9 api.md §3.1: el registro sale del más reciente al más antiguo; el motivo y el actor, solo para quien puede reabrir esa evaluación', function (): void {
    $s = califTransitionsWorld('calif-trans-log');
    $tutor = califTutor($s);
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    $this->travel(1)->minutes();
    califTransition($s, 'A', 'reopening', ['reason' => 'Rectificación'])->assertOk();
    califTransition($s, 'B', 'closure', ['confirm_missing' => true])->assertOk();
    $path = fn (string $k): string => "/group-evaluations/{$s['evaluation'][$k]}/transitions";

    $full = Calif::send($s, 'GET', $path('A'), [], $tutor)->assertOk()->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.kind', 'reapertura')->assertJsonPath('data.0.reason', 'Rectificación')
        ->assertJsonPath('data.1.kind', 'cierre')->assertJsonPath('data.1.missing_grades', 4);
    expect($full->json('data.0.actor'))->toBeString()->not->toBe('');

    // Tutora de A que solo imparte en B: lee el registro de B, sin motivo ni actor.
    $limited = Calif::send($s, 'GET', $path('B'), [], $tutor)->assertOk()->json('data.0');
    expect(array_keys($limited))->toBe(['kind', 'occurred_at', 'missing_grades']);

    // Docente con `evaluacion.leer` en `clase`.
    $teacher = Api::userWithScopes($s['tenant'], $s['admin'], 'lectora', ['evaluacion.leer' => 'clase']);
    Calif::send($s, 'GET', $path('A'), [], $teacher)->assertNotFound();
});

test('CA-CALIF-041 RN-CALIF-28 funcional.md §14.2 P11: no se cierra el curso con evaluaciones abiertas o sin publicar; la entrada solo lleva recuentos', function (): void {
    $s = califTransitionsWorld('calif-trans-yearclose');
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    $close = "/academic-years/{$s['year']->public_id}/status";

    $response = Calif::send($s, 'POST', $close, ['status' => 'cerrado'])->assertStatus(409);
    $entry = collect($response->json('errors.closure'))->firstWhere('code', 'calif.conflict.unpublished_evaluations');
    expect($entry['params'])->toBe(['open' => 1, 'unpublished' => 1])
        ->and(json_encode($entry))->not->toContain($s['evaluation']['A'])->not->toContain($s['evaluation']['B']);

    califTransition($s, 'A', 'publication')->assertOk();
    califTransition($s, 'B', 'closure', ['confirm_missing' => true])->assertOk();
    califTransition($s, 'B', 'publication')->assertOk();

    Calif::send($s, 'POST', $close, ['status' => 'cerrado'])->assertOk()->assertJsonPath('status', 'cerrado');
});

test('api.md §3.1: a igual instante sale primero la transición escrita después', function (): void {
    $s = califTransitionsWorld('calif-trans-order');
    $this->freezeTime();
    califTransition($s, 'A', 'closure', ['confirm_missing' => true])->assertOk();
    califTransition($s, 'A', 'publication')->assertOk();
    califTransition($s, 'A', 'reopening', ['reason' => 'Rectificación'])->assertOk();

    expect(Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/transitions")->assertOk()->json('data.*.kind'))
        ->toBe(['retirada_publicacion', 'reapertura', 'publicacion', 'cierre']);
});
