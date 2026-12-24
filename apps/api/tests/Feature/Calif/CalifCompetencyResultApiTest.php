<?php

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\CompetencyResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-c2), competencias-1.16-c.md §6.3 y §7: RN-CALIF-90 a -99, CA-CALIF-120 a -130, INV-001, INV-002,
// INV-003, INV-004, INV-010, INV-015. C1 a C4 de interfaz-competencias-1.16.md §2.2.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** `Calif::world()` más escala cualitativa, catálogo de la etapa con dos competencias y el tutor de A (que da clase en B). */
function califResultsWorld(string $slug, bool $catalog = true): array
{
    $s = Calif::world($slug);
    $s['evaluation'] = ['A' => $s['evaluations']['A']->public_id, 'B' => $s['evaluations']['B']->public_id];
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $qualitative = Calif::send($s, 'POST', '/grading-scales', Scales::qualitative($s['year']->public_id))->assertCreated();
    $s['cual'] = $qualitative->json('public_id');
    $s['values'] = array_column($qualitative->json('values'), 'public_id');

    if ($catalog) {
        $s['catalog'] = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level'], 'grading_scale' => $s['cual']])->assertCreated()->json('public_id');

        foreach (['UNO', 'DOS'] as $code) {
            $s['competency'][$code] = Calif::send($s, 'POST', "/competency-catalogs/{$s['catalog']}/competencies", ['code' => $code, 'name_translations' => ['es-ES' => "Competencia {$code}"]])->assertCreated()->json('public_id');
        }
    }

    $s['tutor'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['evaluacion_competencias.leer' => 'grupo', 'evaluacion_competencias.actualizar' => 'grupo', 'evaluacion.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['tutor']->public_id]])->assertOk();
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/subjects", ['subjects' => [$s['api']['subject'], $s['len']]])->assertOk();
    Tt::postAssignment($s['tenant'], $s['admin'], $s['tutor'], $s['groupB'], $s['len'])->assertCreated();

    return $s;
}

function califResultsGet(array $s, string $evaluation = 'A', ?object $user = null): TestResponse
{
    return Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation'][$evaluation]}/competency-results", [], $user);
}

/** @param  list<array{0: int, 1: string, 2: int|null}>  $cells  [matrícula, código, índice de valor] */
function califResultsPut(array $s, array $cells, string $evaluation = 'A', ?object $user = null): TestResponse
{
    return Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation'][$evaluation]}/competency-results", ['results' => array_map(static fn (array $c): array => [
        'enrollment' => $s['matricula'][$c[0]],
        'competency' => $s['competency'][$c[1]],
        'scale_value' => $c[2] === null ? null : $s['values'][$c[2]],
    ], $cells)], $user);
}

function califResultsLive(array $s): int
{
    return Calif::as($s, fn (): int => CompetencyResult::query()->count());
}

function califResultsTransition(array $s, string $action, array $body = []): TestResponse
{
    return Calif::send($s, 'POST', "/group-evaluations/{$s['evaluation']['A']}/{$action}", $body);
}

test('CA-CALIF-120 RN-CALIF-94 CA-CALIF-129: el tutor de A que da clase en B escribe en A, en B es 404 y lee las dos; un docente sin tutoría es 403', function (): void {
    $s = califResultsWorld('calif-res-tutor');

    califResultsPut($s, [[0, 'UNO', 0]], 'A', $s['tutor'])->assertOk()->assertJsonPath('data.results.0.scale_value', $s['values'][0]);
    califResultsPut($s, [[2, 'UNO', 0]], 'B', $s['tutor'])->assertNotFound();
    Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['B']}/competency-results", ['results' => 'x'], $s['tutor'])->assertNotFound();

    califResultsGet($s, 'A', $s['tutor'])->assertOk()->assertJsonPath('data.writable', true)
        ->assertJsonCount(2, 'data.competencies')->assertJsonCount(2, 'data.enrollments');
    califResultsGet($s, 'B', $s['tutor'])->assertOk()->assertJsonPath('data.writable', false);
    califResultsGet($s, 'A', $s['users']['p'])->assertForbidden();
    califResultsPut($s, [[0, 'UNO', 1]], 'A', $s['users']['p'])->assertForbidden();
    expect(califResultsLive($s))->toBe(1);
});

test('CA-CALIF-121 RN-CALIF-90 RN-CALIF-92: un elemento inválido rechaza el conjunto entero', function (): void {
    $s = califResultsWorld('calif-res-invalid');
    $good = ['enrollment' => $s['matricula'][0], 'competency' => $s['competency']['UNO'], 'scale_value' => $s['values'][0]];
    $send = fn (array $items): TestResponse => Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['A']}/competency-results", ['results' => $items]);

    foreach ([
        [['enrollment' => $s['matricula'][2]], 'results.1.enrollment', 'calif.validation.enrollment_not_in_group'],
        [['competency' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'results.1.competency', 'calif.validation.competency_not_in_catalog'],
        [['scale_value' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'results.1.scale_value', 'calif.validation.value_not_in_scale'],
        [['value' => 1], 'results.1.value', 'calif.validation.unknown_field'],
    ] as [$override, $field, $code]) {
        $bad = $override + ['enrollment' => $s['matricula'][1]] + $good;
        expect(Scales::errorCode($send([$good, $bad])->assertStatus(422), $field))->toBe($code);
    }

    expect(Scales::errorCode($send([$good, $good])->assertStatus(422), 'results.1.competency'))->toBe('calif.validation.duplicate_result');
    $send([['enrollment' => $s['matricula'][0], 'competency' => $s['competency']['UNO']]])->assertStatus(422);
    Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation']['A']}/competency-results", [])->assertStatus(422);
    expect(califResultsLive($s))->toBe(0);
});

test('CA-CALIF-122 CA-CALIF-128: repetir no escribe ni audita, null borra, y cada lectura correcta deja una fila read sin valores', function (): void {
    $s = califResultsWorld('calif-res-idem');
    califResultsPut($s, [[0, 'UNO', 0], [1, 'DOS', 1]])->assertOk();
    $audits = Scales::auditCount($s['tenant']);

    califResultsPut($s, [[0, 'UNO', 0], [1, 'DOS', 1], [1, 'UNO', null]])->assertOk();
    expect(Scales::auditCount($s['tenant']))->toBe($audits);

    califResultsPut($s, [[0, 'UNO', null]])->assertOk()->assertJsonPath('data.results.0.scale_value', null);
    expect(califResultsLive($s))->toBe(1)
        ->and(Scales::audit($s['tenant'], 'competency_result', 'deleted'))->toHaveCount(1);

    $reads = fn (): int => Scales::audit($s['tenant'], 'group_evaluation', 'read')->count();
    $before = $reads();
    califResultsGet($s)->assertOk();
    expect($reads())->toBe($before + 1)
        ->and(json_encode(Scales::audit($s['tenant'], 'group_evaluation', 'read')))->not->toContain($s['values'][1]);
    califResultsGet($s, 'A', $s['users']['p'])->assertForbidden();
    Calif::send($s, 'GET', '/group-evaluations/01ZZZZZZZZZZZZZZZZZZZZZZZZ/competency-results')->assertNotFound();
    expect($reads())->toBe($before + 1);
});

test('CA-CALIF-124 RN-CALIF-95: la familia solo ve lo publicado de su hijo, lo pierde al reabrir o revocar y lo encuentra en el historial', function (): void {
    $s = califResultsWorld('calif-res-family');
    califResultsPut($s, [[0, 'UNO', 0], [1, 'UNO', 1]])->assertOk();
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $family = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia0', ['evaluacion_competencias.leer' => 'unidad_familiar', 'calificacion.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $family, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');
    $record = fn (): TestResponse => Calif::send($s, 'GET', "/students/{$s['students'][0]['public_id']}/academic-record", [], $family)->assertOk();

    califResultsGet($s, 'A', $family)->assertNotFound();
    califResultsTransition($s, 'closure', ['confirm_missing' => true])->assertOk();
    califResultsGet($s, 'A', $family)->assertNotFound();
    $record()->assertJsonPath('data.academic_years', []);

    califResultsTransition($s, 'publication')->assertOk();
    califResultsGet($s, 'A', $family)->assertOk()->assertJsonCount(1, 'data.enrollments')
        ->assertJsonPath('data.enrollments.0.enrollment', $s['matricula'][0])->assertJsonPath('data.writable', false);
    $record()->assertJsonPath('data.academic_years.0.enrollments.0.evaluations.0.group_evaluation', $s['evaluation']['A'])
        ->assertJsonPath('data.academic_years.0.enrollments.0.evaluations.0.grades', []);
    califResultsGet($s, 'B', $family)->assertNotFound();

    califResultsTransition($s, 'reopening', ['reason' => 'Corrección'])->assertOk();
    califResultsGet($s, 'A', $family)->assertNotFound();
    califResultsTransition($s, 'closure', ['confirm_missing' => true])->assertOk();
    califResultsTransition($s, 'publication')->assertOk();
    Tt::send($s['tenant'], $s['admin'], 'POST', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertSuccessful();
    califResultsGet($s, 'A', $family)->assertNotFound();
});

test('CA-CALIF-125 RN-CALIF-96 C3: una final sin valoraciones pide confirmación con el recuento', function (): void {
    $s = califResultsWorld('calif-res-close');
    Calif::grade($s, 'A', $s['enrollments'][0], 'mat');
    Calif::grade($s, 'A', $s['enrollments'][0], 'len');
    Calif::grade($s, 'A', $s['enrollments'][1], 'mat');

    // Faltan las dos cosas: un solo error con ambos recuentos.
    califResultsTransition($s, 'closure')->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.missing_grades')
        ->assertJsonPath('errors.conflict.0.params.missing', 1)
        ->assertJsonPath('errors.conflict.0.params.missing_competencies', 4);

    Calif::grade($s, 'A', $s['enrollments'][1], 'len');
    califResultsPut($s, [[0, 'UNO', 0]])->assertOk();
    califResultsTransition($s, 'closure')->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.missing_competencies')
        ->assertJsonPath('errors.conflict.0.params.missing_competencies', 3);
    califResultsTransition($s, 'closure', ['confirm_missing' => true])->assertOk();
    califResultsPut($s, [[0, 'DOS', 0]])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.evaluation_closed');

    // CA-CALIF-127: cerrada, solo las competencias con alguna valoración.
    Calif::send($s, 'POST', "/competency-catalogs/{$s['catalog']}/competencies", ['code' => 'TRES', 'name_translations' => ['es-ES' => 'Tres']])->assertCreated();
    califResultsGet($s)->assertOk()->assertJsonCount(1, 'data.competencies')->assertJsonPath('data.competencies.0.code', 'UNO');
});

test('CA-CALIF-125: una parcial sin ninguna valoración no interviene en el cierre', function (): void {
    $s = califResultsWorld('calif-res-partial');
    Calif::as($s, fn () => DB::table('evaluation_periods')->where('id', $s['period']->id)->update(['kind' => 'extraordinaria']));

    califResultsTransition($s, 'closure')->assertStatus(409)->assertJsonMissingPath('errors.conflict.0.params.missing_competencies');
});

test('CA-CALIF-126 RN-CALIF-71 RN-CALIF-73 RN-CALIF-75: con valoraciones no se borra competencia ni catálogo, no se cambia la escala ni se anula la matrícula', function (): void {
    $s = califResultsWorld('calif-res-veto');
    califResultsPut($s, [[0, 'UNO', 0]])->assertOk();

    foreach (["/competencies/{$s['competency']['UNO']}", "/competency-catalogs/{$s['catalog']}"] as $path) {
        Calif::send($s, 'DELETE', $path)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.has_results');
    }

    Calif::send($s, 'PATCH', "/competency-catalogs/{$s['catalog']}", ['grading_scale' => null])->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');
    $annul = Tt::send($s['tenant'], $s['admin'], 'DELETE', "/enrollments/{$s['matricula'][0]}")->assertStatus(409);
    expect(json_encode($annul->json()))->toContain('competency_results');

    Calif::send($s, 'DELETE', "/competencies/{$s['competency']['DOS']}")->assertNoContent();
    expect(califResultsLive($s))->toBe(1);
});

test('CA-CALIF-130 C2 C4: otro centro 404; sin escala 409 y sin enlace; con escala, enlace', function (): void {
    $s = califResultsWorld('calif-res-nocat', false);
    $show = fn () => Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}");

    califResultsGet($s)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.competencies_not_configured');
    $show()->assertOk()->assertJsonPath('competencies_available', false);

    Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level'], 'grading_scale' => $s['cual']])->assertCreated();
    $show()->assertOk()->assertJsonPath('competencies_available', true);
    Calif::send($s, 'GET', '/group-evaluations')->assertOk()->assertJsonPath('data.0.competencies_available', true);
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}", [], $s['tutor'])->assertOk()->assertJsonPath('competencies_available', true);

    $other = califResultsWorld('calif-res-other', false);
    Calif::send($other, 'GET', "/group-evaluations/{$s['evaluation']['A']}/competency-results")->assertNotFound();
    Calif::send($other, 'PUT', "/group-evaluations/{$s['evaluation']['A']}/competency-results", ['results' => []])->assertNotFound();
    expect(califResultsLive($s))->toBe(0);
});
