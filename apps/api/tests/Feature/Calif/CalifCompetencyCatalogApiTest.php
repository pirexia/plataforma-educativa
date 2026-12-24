<?php

use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\CompetencyTemplateHelpers as Templates;

// REQ-CALIF-001 (1.16-c1 T2), competencias-1.16-c.md §6.1 y §7: RN-CALIF-70 a -75, CA-CALIF-100, -101, -107, -109, -110,
// INV-001, INV-002, INV-003, INV-004, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-CALIF-107: un centro nuevo no tiene ningún catálogo', function (): void {
    $s = Templates::centre('calif-cat-new');

    Calif::send($s, 'GET', '/competency-catalogs')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
});

test('CA-CALIF-100 RN-CALIF-70: una etapa admite un catálogo; el segundo es 422 catalog_exists y el alta queda auditada', function (): void {
    $s = Templates::centre('calif-cat-one');

    $catalog = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level']])
        ->assertCreated()
        ->assertJsonPath('education_level', $s['api']['level'])
        ->assertJsonPath('academic_year', $s['year']->public_id)
        ->assertJsonPath('grading_scale', null)
        ->assertJsonPath('competencies', [])
        ->json('public_id');

    $again = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level']])->assertStatus(422);
    expect(Scales::errorCode($again, 'education_level'))->toBe('calif.validation.catalog_exists')
        ->and(Scales::audit($s['tenant'], 'competency_catalog', 'created'))->toHaveCount(1);

    Calif::send($s, 'GET', "/competency-catalogs?education_level={$s['api']['level']}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.public_id', $catalog);
    Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->assertOk()->assertJsonPath('competencies', []);
});

test('CA-CALIF-101 RN-CALIF-71: solo una escala cualitativa del curso; numérica, mixta u otro curso son 422 y nada cambia', function (): void {
    $s = Templates::centre('calif-cat-scale');
    $mixed = Calif::send($s, 'POST', '/grading-scales', Scales::mixed($s['year']->public_id))->assertCreated()->json('public_id');
    $planning = En::planningYear($s);
    $foreignYear = Calif::send($s, 'POST', '/grading-scales', Scales::qualitative($planning['year']->public_id, ['code' => 'CUAL2']))->assertCreated()->json('public_id');
    $catalog = Templates::catalog($s);

    foreach ([[$s['scale'], 'calif.validation.scale_not_qualitative'], [$mixed, 'calif.validation.scale_not_qualitative'], [$foreignYear, 'calif.validation.parent_not_found']] as [$scale, $code]) {
        $response = Calif::send($s, 'PATCH', "/competency-catalogs/{$catalog}", ['grading_scale' => $scale])->assertStatus(422);
        expect(Scales::errorCode($response, 'grading_scale'))->toBe($code);
    }

    Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->assertJsonPath('grading_scale', null);
    Calif::send($s, 'PATCH', "/competency-catalogs/{$catalog}", ['grading_scale' => $s['cual']])->assertOk()->assertJsonPath('grading_scale', $s['cual']);
    Calif::send($s, 'PATCH', "/competency-catalogs/{$catalog}", [])->assertOk()->assertJsonPath('grading_scale', $s['cual']);
    Calif::send($s, 'PATCH', "/competency-catalogs/{$catalog}", ['education_level' => $s['api']['level']])->assertStatus(422);
    Calif::send($s, 'PATCH', "/competency-catalogs/{$catalog}", ['grading_scale' => null])->assertOk()->assertJsonPath('grading_scale', null);
});

test('CA-CALIF-109 RN-CALIF-75: la etapa con catálogo no se borra y la escala asignada no se altera ni se borra', function (): void {
    $s = Templates::centre('calif-cat-veto');
    $catalog = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level'], 'grading_scale' => $s['cual']])->assertCreated()->json('public_id');

    foreach (["/education-levels/{$s['api']['level']}", "/grading-scales/{$s['cual']}"] as $path) {
        $response = Calif::send($s, 'DELETE', $path)->assertStatus(409);
        expect($response->json('errors.dependents.0.params.dependents'))->toContain('competency_catalogs');
    }

    Calif::send($s, 'DELETE', "/competency-catalogs/{$catalog}")->assertNoContent();
    Calif::send($s, 'DELETE', "/grading-scales/{$s['cual']}")->assertNoContent();
});

test('RN-CALIF-72 RN-CALIF-74: competencias y descriptores se crean, editan y borran, con código único y auditoría', function (): void {
    $s = Templates::centre('calif-cat-items');
    $catalog = Templates::catalog($s);
    $post = fn (string $code, string $name = 'Competencia propia') => Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => $code, 'name_translations' => ['es-ES' => $name]]);

    $first = $post('UNO')->assertCreated()->assertJsonPath('position', 1)->assertJsonPath('template_key', null)->assertJsonPath('name', 'Competencia propia')->assertJsonPath('name_locale', 'es-ES')->json('public_id');
    $second = $post('DOS')->assertCreated()->assertJsonPath('position', 2)->json('public_id');

    expect(Scales::errorCode($post('UNO')->assertStatus(422), 'code'))->toBe('calif.validation.code_taken')
        ->and(Scales::errorCode(Calif::send($s, 'PATCH', "/competencies/{$second}", ['code' => 'UNO'])->assertStatus(422), 'code'))->toBe('calif.validation.code_taken');

    $post('X', str_repeat('a', 201))->assertStatus(422);
    $post(str_repeat('a', 21))->assertStatus(422);
    Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'T', 'name_translations' => ['es-ES' => 'n'], 'template_key' => 'k'])->assertStatus(422);
    Calif::send($s, 'PATCH', "/competencies/{$first}", ['template_version' => 2])->assertStatus(422);
    Calif::send($s, 'PATCH', "/competencies/{$first}", ['code' => 'UNO', 'name_translations' => ['en' => 'Own']])->assertStatus(422);
    Calif::send($s, 'PATCH', "/competencies/{$first}", ['name_translations' => ['es-ES' => 'Editada'], 'position' => 5])->assertOk()->assertJsonPath('name', 'Editada')->assertJsonPath('position', 5);

    $put = fn (array $items) => Calif::send($s, 'PUT', "/competencies/{$first}/descriptors", ['descriptors' => $items]);
    $text = fn (string $t): array => ['es-ES' => $t];
    $saved = $put([['code' => 'A', 'description_translations' => $text('a')], ['code' => 'B', 'description_translations' => $text('b')]])
        ->assertOk()->assertJsonCount(2, 'descriptors')->json('descriptors');

    $audits = Scales::auditCount($s['tenant']);
    $put([['public_id' => $saved[0]['public_id'], 'code' => 'A', 'description_translations' => $text('a')], ['public_id' => $saved[1]['public_id'], 'code' => 'B', 'description_translations' => $text('b')]])->assertOk();
    expect(Scales::auditCount($s['tenant']))->toBe($audits);

    // Intercambio de códigos: el índice único no es diferible.
    $put([['public_id' => $saved[0]['public_id'], 'code' => 'B', 'description_translations' => $text('a')], ['public_id' => $saved[1]['public_id'], 'code' => 'A', 'description_translations' => $text('b')]])
        ->assertOk()->assertJsonPath('descriptors.0.code', 'B')->assertJsonPath('descriptors.1.code', 'A');

    expect(Scales::errorCode($put([['code' => 'Z', 'description_translations' => $text('z')], ['code' => 'Z', 'description_translations' => $text('z')]])->assertStatus(422), 'descriptors.1.code'))->toBe('calif.validation.code_taken')
        ->and(Scales::errorCode($put([['public_id' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ', 'code' => 'Q', 'description_translations' => $text('q')]])->assertStatus(422), 'descriptors.0.public_id'))->toBe('calif.validation.parent_not_found');
    $put([['code' => 'L', 'description_translations' => $text(str_repeat('a', 1001))]])->assertStatus(422);
    $put([['code' => 'K', 'description_translations' => $text('k'), 'template_key' => 'x']])->assertStatus(422);
    expect(Scales::errorCode($put(array_map(fn (int $i): array => ['code' => "D{$i}", 'description_translations' => $text('d')], range(1, 31)))->assertStatus(422), 'descriptors'))->toBe('calif.validation.too_many_items');

    // Issue #1047: el tope va antes que las reglas de cada elemento, y las claves desconocidas se acotan.
    expect($put(array_fill(0, 31, ['nada' => 1]))->assertStatus(422)->json('errors'))->toHaveKeys(['descriptors'])->toHaveCount(1);
    $noise = array_fill_keys(array_map(fn (int $i): string => str_repeat('k', 100).$i, range(1, 50)), 1);
    $errors = $put([['code' => 'N', 'description_translations' => $text('n')] + $noise])->assertStatus(422)->json('errors');
    expect($errors)->toHaveCount(1)->toHaveKey('descriptors.0.'.str_repeat('k', 40));

    $put([['public_id' => $saved[1]['public_id'], 'code' => 'A', 'description_translations' => $text('b')]])->assertOk()->assertJsonCount(1, 'descriptors');
    Calif::send($s, 'DELETE', "/competencies/{$first}")->assertNoContent();

    expect(Tt::count($s['tenant'], 'competency_descriptors'))->toBe(0)
        ->and(Scales::audit($s['tenant'], 'competency', 'deleted'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'competency_descriptor', 'deleted'))->toHaveCount(2);

    Calif::send($s, 'DELETE', "/competency-catalogs/{$catalog}")->assertNoContent();
    expect(Tt::count($s['tenant'], 'competencies'))->toBe(0)
        ->and(Tt::count($s['tenant'], 'competency_catalogs'))->toBe(0);
});

test('RN-CALIF-72: a lo sumo 30 competencias por catálogo', function (): void {
    $s = Templates::centre('calif-cat-cap');
    $catalog = Templates::catalog($s);

    foreach (range(1, 30) as $i) {
        Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => "C{$i}", 'name_translations' => ['es-ES' => 'n']])->assertCreated();
    }

    $response = Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'C31', 'name_translations' => ['es-ES' => 'n']])->assertStatus(422);
    expect(Scales::errorCode($response, 'competencies'))->toBe('calif.validation.too_many_items');
});

test('CA-CALIF-110 INV-002: sin configuracion_evaluacion es 403 y con solo leer no se escribe', function (): void {
    $s = Templates::centre('calif-cat-perm');
    $catalog = Templates::catalog($s);
    $competency = Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'C', 'name_translations' => ['es-ES' => 'n']])->assertCreated()->json('public_id');
    $none = Api::userWithScopes($s['tenant'], $s['admin'], 'sinperm', ['calificacion.leer' => 'todos']);
    $reader = Api::userWithScopes($s['tenant'], $s['admin'], 'lector', ['configuracion_evaluacion.leer' => 'todos']);

    $reads = ['/competency-templates', '/competency-catalogs', "/competency-catalogs/{$catalog}"];
    $writes = [
        ['POST', '/competency-catalogs'],
        ['PATCH', "/competency-catalogs/{$catalog}"],
        ['DELETE', "/competency-catalogs/{$catalog}"],
        ['POST', "/competency-catalogs/{$catalog}/template-import"],
        ['POST', "/competency-catalogs/{$catalog}/competencies"],
        ['PATCH', "/competencies/{$competency}"],
        ['DELETE', "/competencies/{$competency}"],
        ['PUT', "/competencies/{$competency}/descriptors"],
    ];

    foreach ($reads as $path) {
        Calif::send($s, 'GET', $path, [], $none)->assertStatus(403);
        Calif::send($s, 'GET', $path, [], $reader)->assertOk();
    }

    foreach ($writes as [$method, $path]) {
        $body = ['code' => 'X', 'name_translations' => ['es-ES' => 'x'], 'descriptors' => []];
        Calif::send($s, $method, $path, $body, $none)->assertStatus(403);
        Calif::send($s, $method, $path, $body, $reader)->assertStatus(403);
    }

    expect(Tt::count($s['tenant'], 'competencies'))->toBe(1);
});

test('CA-CALIF-110 INV-001: un identificador de otro centro es 404 en listado, detalle y escrituras, y nada cambia', function (): void {
    $a = Templates::centre('calif-cat-iso-a');
    $catalog = Templates::catalog($a);
    $competency = Calif::send($a, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'C', 'name_translations' => ['es-ES' => 'n']])->assertCreated()->json('public_id');
    $b = Templates::centre('calif-cat-iso-b');

    Calif::send($b, 'GET', '/competency-catalogs')->assertOk()->assertJsonPath('meta.total', 0);
    Calif::send($b, 'GET', "/competency-catalogs?education_level={$a['api']['level']}")->assertOk()->assertJsonPath('meta.total', 0);
    Calif::send($b, 'GET', "/competency-catalogs/{$catalog}")->assertStatus(404);

    $body = ['code' => 'X', 'name_translations' => ['es-ES' => 'x'], 'descriptors' => [], 'grading_scale' => null];

    foreach ([
        ['PATCH', "/competency-catalogs/{$catalog}"], ['DELETE', "/competency-catalogs/{$catalog}"],
        ['POST', "/competency-catalogs/{$catalog}/template-import"], ['POST', "/competency-catalogs/{$catalog}/competencies"],
        ['PATCH', "/competencies/{$competency}"], ['DELETE', "/competencies/{$competency}"], ['PUT', "/competencies/{$competency}/descriptors"],
    ] as [$method, $path]) {
        Calif::send($b, $method, $path, $body)->assertStatus(404);
    }

    // Padres del cuerpo de otro centro: como si no existieran.
    $foreign = Calif::send($b, 'POST', '/competency-catalogs', ['education_level' => $a['api']['level']])->assertStatus(422);
    $scale = Calif::send($b, 'POST', '/competency-catalogs', ['education_level' => $b['api']['level'], 'grading_scale' => $a['cual']])->assertStatus(422);
    expect(Scales::errorCode($foreign, 'education_level'))->toBe('calif.validation.parent_not_found')
        ->and(Scales::errorCode($scale, 'grading_scale'))->toBe('calif.validation.parent_not_found')
        ->and(Calif::as($a, fn (): int => CompetencyCatalog::query()->count()))->toBe(1);
});

test('CA-CALIF-110: un curso cerrado sin curso_historico.leer es 404 y escribir en él es 409', function (): void {
    $s = Templates::centre('calif-cat-closed');
    $catalog = Templates::catalog($s);
    $competency = Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'C', 'name_translations' => ['es-ES' => 'n']])->assertCreated()->json('public_id');
    $user = Api::userWithScopes($s['tenant'], $s['admin'], 'sinhist', ['configuracion_evaluacion.leer' => 'todos', 'configuracion_evaluacion.actualizar' => 'todos']);
    En::closeYear($s, $s['year']);

    Calif::send($s, 'GET', "/competency-catalogs/{$catalog}", [], $user)->assertStatus(404);
    Calif::send($s, 'PATCH', "/competencies/{$competency}", ['position' => 3], $user)->assertStatus(404);
    Calif::send($s, 'PATCH', "/competencies/{$competency}", ['position' => 3])->assertStatus(409);
    Calif::send($s, 'DELETE', "/competency-catalogs/{$catalog}")->assertStatus(409);
    Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->assertOk();
});

test('RN-CALIF-72 (#1045, #1046): la query no sustituye al cuerpo, y lo que se guarda es lo que se validó: 422, nunca 500 ni borrado', function (): void {
    $s = Calif::world('calif-comp-body');
    $catalog = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level']])->assertCreated()->json('public_id');
    $path = "/competency-catalogs/{$catalog}/competencies";
    $names = ['name_translations' => ['es-ES' => 'Competencia']];
    $competency = Calif::send($s, 'POST', $path, ['code' => 'CCL', 'position' => ''] + $names)->assertCreated()->assertJsonPath('position', 1)->json('public_id');
    Calif::send($s, 'PUT', "/competencies/{$competency}/descriptors", ['descriptors' => [['code' => 'CCL1', 'description_translations' => ['es-ES' => 'Texto']]]])->assertOk();

    // #1045: con la query como fuente de la validación, borraba los descriptores con un 200.
    Calif::send($s, 'PUT', "/competencies/{$competency}/descriptors?descriptors[0][code]=CCL1")->assertStatus(422);
    Calif::send($s, 'POST', "{$path}?code=CP", $names)->assertStatus(422);
    Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->assertJsonCount(1, 'competencies.0.descriptors');

    // #1046: `trim()` no quita U+00A0; `Str::trim`, sí.
    $nbsp = str_repeat("\u{00A0}", 3);
    Calif::send($s, 'POST', $path, ['code' => $nbsp] + $names)->assertStatus(422);
    Calif::send($s, 'PATCH', "/competencies/{$competency}", ['code' => $nbsp])->assertStatus(422);
    Calif::send($s, 'PUT', "/competencies/{$competency}/descriptors", ['descriptors' => [['code' => $nbsp, 'description_translations' => ['es-ES' => 'x']]]])->assertStatus(422);
    Calif::send($s, 'POST', $path, ['code' => str_repeat("\u{00A0}", 20).'A'] + $names)->assertStatus(422);
    Calif::send($s, 'PATCH', "/competencies/{$competency}", ['code' => "{$nbsp}CD{$nbsp}"])->assertOk()->assertJsonPath('code', 'CD');
});
