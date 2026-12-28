<?php

use App\Models\User;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadScaleHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\InfReportHelpers as Rep;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-002 (1.18-c, tramo 2), funcional.md §13.4, api.md §3: escala del ciclo, indicadores, informe en borrador y sus
// lecturas. CA-INF-040 a -042, -051, -052, -055, -057, -110; INV-001, INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const INF_REPORT_TEACHER = ['informe_desarrollo.leer' => 'grupo', 'informe_desarrollo.crear' => 'grupo', 'informe_desarrollo.actualizar' => 'grupo'];

/** Centro con los grupos A y B con tramo, escala del ciclo, período, un indicador y una educadora por grupo. */
function infDevWorld(string $slug): array
{
    $s = Inf::world($slug);
    AcadApiHelpers::setLocales($s['tenant'], $s['admin'], 'es-ES', ['es-ES', 'de', 'fr']);
    $s['cycle'] = Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::band($s, $s['groupB']);
    $s['a'] = Inf::enroll($s, $s['groupA'], 'Alfa');
    $s['b'] = Inf::enroll($s, $s['groupB'], 'Beta');
    $s['scale'] = Rep::scale($s);
    Inf::send($s, 'PATCH', "/infant-cycle-levels/{$s['cycle']}", ['development_scale' => $s['scale']])->assertOk();
    $s['period'] = Rep::period($s);
    $s['indicator'] = infDevIndicator($s)->assertCreated()->json('public_id');
    $s['values'] = Inf::send($s, 'GET', "/grading-scales/{$s['scale']}")->assertOk()->json('values.*.public_id');
    $s['teacherA'] = infDevTeacher($s, 'educadora_a', $s['groupA']);
    $s['teacherB'] = infDevTeacher($s, 'educadora_b', $s['groupB']);

    return $s;
}

function infDevTeacher(array $s, string $code, string $group): User
{
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], $code, INF_REPORT_TEACHER);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$group}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();

    return $teacher;
}

function infDevIndicator(array $s, array $body = [], ?User $user = null): TestResponse
{
    return Inf::send($s, 'POST', '/infant-development-indicators', $body + [
        'academic_year' => $s['year']->public_id, 'area' => 'armonia', 'age_band' => '1-2', 'position' => 1,
        'text' => ['es-ES' => 'Come solo', 'de' => 'Isst selbstständig'],
    ], $user);
}

function infDevCreate(array $s, string $enrollment, ?User $user = null, array $body = []): TestResponse
{
    return Inf::send($s, 'POST', '/infant-development-reports', $body + ['enrollment' => $enrollment, 'kind' => 'periodo', 'period' => $s['period']], $user);
}

function infDevPatch(array $s, string $report, array $body, ?User $user = null): TestResponse
{
    return Inf::send($s, 'PATCH', "/infant-development-reports/{$report}", $body, $user);
}

/** @return list<array<string, mixed>> filas `read` de informes */
function infDevReads(array $s): array
{
    $rows = [];

    foreach (['infant_development_report', 'infant_group', 'person'] as $type) {
        foreach (Alum::audit($s['tenant'], $type, 'read') as $row) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function infDevCode(TestResponse $response, string $field): ?string
{
    return $response->assertStatus(422)->json('errors')[$field][0]['code'] ?? null;
}

test('CA-INF-040 RN-INF-43: el informe en borrador guarda valoraciones y observaciones, quita las nulas y no devuelve ningún número de calificación', function (): void {
    $s = infDevWorld('inf-dev-draft');
    $report = infDevCreate($s, $s['a'], $s['teacherA'])->assertCreated()
        ->assertJsonPath('status', 'borrador')->assertJsonPath('version', 1)->assertJsonPath('age_band', '1-2')
        ->assertJsonPath('areas.0.ratings.0.scale_value', null)->assertJsonPath('scale.public_id', $s['scale']);

    $detail = infDevPatch($s, $report->json('public_id'), [
        'global_comment' => 'Comentario ficticio',
        'ratings' => [['indicator' => $s['indicator'], 'scale_value' => $s['values'][2]]],
        'area_notes' => [['area' => 'armonia', 'observation' => 'Observación ficticia']],
    ], $s['teacherA'])->assertOk()
        ->assertJsonPath('areas.0.ratings.0.scale_value.label', 'Bien')
        ->assertJsonPath('areas.0.observation', 'Observación ficticia')
        ->assertJsonPath('global_comment', 'Comentario ficticio')
        ->assertJsonPath('authored_by.display_name', fn (?string $name): bool => $name !== null)
        ->assertJsonPath('versions.0.version', 1);

    expect($detail->json('scale.values.0'))->toHaveKeys(['public_id', 'label'])->not->toHaveKeys(['range_min', 'range_max', 'is_passing'])
        ->and(json_encode($detail->json()))->not->toContain('passing')->not->toContain('range_')->not->toContain('min_value');

    infDevPatch($s, $report->json('public_id'), [
        'global_comment' => null,
        'ratings' => [['indicator' => $s['indicator'], 'scale_value' => null]],
        'area_notes' => [['area' => 'armonia', 'observation' => '']],
    ], $s['teacherA'])->assertOk()->assertJsonPath('areas.0.ratings.0.scale_value', null)->assertJsonPath('areas.0.observation', null)->assertJsonPath('global_comment', null);

    expect(infDevCode(infDevPatch($s, $report->json('public_id'), [], $s['teacherA']), 'body'))->toBe('inf.validation.no_changes');
});

test('CA-INF-041 ADR-062: el texto del indicador sale en el idioma de quien lo pide, con respaldo; solo se escribe con ámbito todos', function (): void {
    $s = infDevWorld('inf-dev-locale');
    $report = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    $get = function (string $path, string $locale) use ($s): TestResponse {
        // El idioma del usuario manda sobre `Accept-Language`.
        Rep::in($s, fn () => DB::table('people')->where('id', $s['admin']->person_id)->update(['locale' => $locale]));
        resetSessionState();

        return test()->actingAs(Rep::in($s, fn (): User => User::query()->findOrFail($s['admin']->id)))->getJson(AcadApiHelpers::url($s['tenant'], $path));
    };

    $list = "/infant-development-indicators?academic_year={$s['year']->public_id}";
    $get($list, 'de')->assertOk()->assertJsonPath('data.0.text', 'Isst selbstständig');
    $get($list, 'fr')->assertOk()->assertJsonPath('data.0.text', 'Come solo');
    $get($list.'&all_locales=true', 'de')->assertOk()->assertJsonPath('data.0.text.es-ES', 'Come solo')->assertJsonPath('data.0.text.de', 'Isst selbstständig');
    $get("/infant-development-reports/{$report}", 'de')->assertOk()->assertJsonPath('areas.0.ratings.0.indicator.text', 'Isst selbstständig');

    infDevIndicator($s, [], $s['teacherA'])->assertForbidden();
    Inf::send($s, 'GET', $list.'&all_locales=true', [], $s['teacherA'])->assertOk()->assertJsonPath('data.0.text', 'Come solo');
    $partial = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'indicadores_grupo', ['informe_desarrollo.actualizar' => 'grupo']);
    infDevIndicator($s, [], $partial)->assertForbidden();

    expect(infDevCode(infDevIndicator($s, ['area' => 'otra']), 'area'))->toBe('inf.validation.area_invalid')
        ->and(infDevCode(infDevIndicator($s, ['age_band' => '3-4']), 'age_band'))->toBe('inf.validation.age_band_invalid')
        ->and(infDevCode(infDevIndicator($s, ['text' => null]), 'text'))->toBe('inf.validation.text_required')
        ->and(infDevCode(infDevIndicator($s, ['text' => ['es-ES' => 'x', 'en' => 'y']]), 'text.en'))->toBe('translations.locale_not_active')
        ->and(infDevCode(infDevIndicator($s, ['text' => ['es-ES' => str_repeat('a', 501)]]), 'text.es-ES'))->toBe('translations.too_long');
});

test('CA-INF-042 RN-INF-44: un indicador de otro tramo o un valor de otra escala son 422 con su posición y no se guarda nada', function (): void {
    $s = infDevWorld('inf-dev-band');
    $report = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    $older = infDevIndicator($s, ['age_band' => '2-3'])->assertCreated()->json('public_id');
    $other = Rep::scale($s, 'OTRA');
    $foreign = Inf::send($s, 'GET', "/grading-scales/{$other}")->json('values.0.public_id');
    $send = fn (array $ratings): TestResponse => infDevPatch($s, $report, ['global_comment' => 'No debe guardarse', 'ratings' => $ratings]);

    expect(infDevCode($send([['indicator' => $older, 'scale_value' => $s['values'][0]]]), 'ratings.0.indicator'))->toBe('inf.validation.indicator_wrong_band')
        ->and(infDevCode($send([['indicator' => $s['indicator'], 'scale_value' => $foreign]]), 'ratings.0.scale_value'))->toBe('inf.validation.scale_value_wrong_scale')
        ->and(infDevCode($send([['indicator' => $s['scale'], 'scale_value' => $s['values'][0]]]), 'ratings.0.indicator'))->toBe('inf.validation.indicator_not_found')
        ->and(infDevCode(infDevPatch($s, $report, ['area_notes' => [['area' => 'x', 'observation' => 'y']]]), 'area_notes.0.area'))->toBe('inf.validation.area_invalid')
        ->and(Rep::in($s, fn () => DB::table('infant_development_reports')->value('global_comment')))->toBeNull()
        ->and(Rep::in($s, fn () => DB::table('infant_development_report_ratings')->count()))->toBe(0);
});

test('CA-INF-055: escala numérica o ciclo sin escala, período de otra etapa o mal indicado y duplicado son 422 y no se guarda nada', function (): void {
    $s = infDevWorld('inf-dev-scale');
    $numeric = Inf::send($s, 'POST', '/grading-scales', AcadScaleHelpers::numeric($s['year']->public_id))->assertCreated()->json('public_id');
    $cycle = fn (?string $scale): TestResponse => Inf::send($s, 'PATCH', "/infant-cycle-levels/{$s['cycle']}", ['development_scale' => $scale]);

    expect(infDevCode($cycle($numeric), 'development_scale'))->toBe('inf.validation.scale_not_qualitative')
        ->and(infDevCode($cycle($s['indicator']), 'development_scale'))->toBe('inf.validation.scale_not_found');

    $otherPeriod = Rep::period($s, 'INF2');
    expect(infDevCode(infDevCreate($s, $s['a'], null, ['period' => $otherPeriod]), 'period'))->toBe('inf.validation.period_not_in_level')
        ->and(infDevCode(infDevCreate($s, $s['a'], null, ['period' => null]), 'period'))->toBe('inf.validation.period_required')
        ->and(infDevCode(infDevCreate($s, $s['a'], null, ['kind' => 'final_ciclo']), 'period'))->toBe('inf.validation.period_not_allowed')
        ->and(infDevCode(infDevCreate($s, $s['a'], null, ['period' => $s['indicator']]), 'period'))->toBe('inf.validation.period_not_in_academic_year');

    $cycle(null)->assertOk()->assertJsonPath('development_scale', null);
    expect(infDevCode(infDevCreate($s, $s['a']), 'enrollment'))->toBe('inf.validation.scale_not_configured')
        ->and(Rep::in($s, fn () => DB::table('infant_development_reports')->count()))->toBe(0);

    $cycle($s['scale'])->assertOk()->assertJsonPath('development_scale.public_id', $s['scale']);
    infDevCreate($s, $s['a'])->assertCreated();
    expect(infDevCode(infDevCreate($s, $s['a']), 'enrollment'))->toBe('inf.validation.report_exists');
    infDevCreate($s, $s['a'], null, ['kind' => 'final_ciclo', 'period' => null])->assertCreated()->assertJsonPath('period', null);
});

test('CA-INF-057: fuera de borrador un indicador nuevo no altera el informe; cambiar el texto de uno valorado es 409; el informe conserva su escala', function (): void {
    $s = infDevWorld('inf-dev-frozen');
    $report = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    infDevPatch($s, $report, ['ratings' => [['indicator' => $s['indicator'], 'scale_value' => $s['values'][0]]]])->assertOk();
    $patch = fn (array $body): TestResponse => Inf::send($s, 'PATCH', "/infant-development-indicators/{$s['indicator']}", $body);

    $patch(['text' => ['es-ES' => 'Come sin ayuda']])->assertOk();
    Inf::send($s, 'DELETE', "/infant-development-indicators/{$s['indicator']}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.indicator_in_use');

    $model = Rep::in($s, fn () => DevelopmentReport::query()->firstOrFail());
    Rep::publish($s, $model);
    $added = infDevIndicator($s, ['position' => 2])->assertCreated()->json('public_id');

    foreach (['publicado', 'sustituido'] as $status) {
        if ($status === 'sustituido') {
            Rep::in($s, fn () => $model->fill(['status' => 'sustituido'])->save());
        }

        $patch(['text' => ['es-ES' => 'Otro texto']])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.indicator_in_use');
        expect(Inf::send($s, 'GET', "/infant-development-reports/{$report}")->assertOk()->json('areas.0.ratings'))->toHaveCount(1);
        infDevPatch($s, $report, ['global_comment' => 'x'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_immutable');
        Inf::send($s, 'DELETE', "/infant-development-reports/{$report}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_immutable');
    }

    $patch(['position' => 3])->assertOk()->assertJsonPath('position', 3);
    Inf::send($s, 'DELETE', "/infant-development-indicators/{$added}")->assertNoContent();

    Inf::send($s, 'PATCH', "/infant-cycle-levels/{$s['cycle']}", ['development_scale' => Rep::scale($s, 'NUEVA')])->assertOk();
    Inf::send($s, 'GET', "/infant-development-reports/{$report}")->assertOk()->assertJsonPath('scale.public_id', $s['scale']);
    Inf::send($s, 'DELETE', "/grading-scales/{$s['scale']}")->assertStatus(409);
});

test('CA-INF-051 INV-002: una educadora solo ve y toca los informes de sus grupos; lo ajeno es 404; sin permiso, 403', function (): void {
    $s = infDevWorld('inf-dev-scope');
    $mine = infDevCreate($s, $s['a'], $s['teacherA'])->assertCreated()->json('public_id');
    $other = infDevCreate($s, $s['b'], $s['teacherB'])->assertCreated()->json('public_id');
    $list = "/infant-development-reports?academic_year={$s['year']->public_id}";

    Inf::send($s, 'GET', $list, [], $s['teacherA'])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.public_id', $mine);
    Inf::send($s, 'GET', $list."&group={$s['groupB']}", [], $s['teacherA'])->assertNotFound();
    Inf::send($s, 'GET', "/infant-development-reports/{$other}", [], $s['teacherA'])->assertNotFound();
    infDevCreate($s, $s['b'], $s['teacherA'])->assertNotFound();
    infDevPatch($s, $other, ['global_comment' => 'x'], $s['teacherA'])->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-development-reports/{$mine}", [], $s['teacherA'])->assertForbidden();
    $secretary = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'sin_permiso', ['alumno.leer' => 'todos']);
    Inf::send($s, 'GET', $list, [], $secretary)->assertForbidden();
    Inf::send($s, 'GET', "/infant-development-reports/{$mine}", [], $secretary)->assertForbidden();

    Inf::send($s, 'DELETE', "/infant-development-reports/{$mine}")->assertNoContent();
    Inf::send($s, 'GET', "/infant-development-reports/{$mine}")->assertNotFound();
});

test('CA-INF-052 CA-INF-110 RN-INF-51: cada lectura deja su fila read sin textos; sin filtros una por grupo; un 404 consume cupo y no deja fila; un PATCH sí', function (): void {
    $s = infDevWorld('inf-dev-audit');
    $mine = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    infDevCreate($s, $s['b'])->assertCreated();
    infDevPatch($s, $mine, ['global_comment' => 'Comentario reservado'])->assertOk();
    expect(infDevReads($s))->toHaveCount(1);

    Inf::send($s, 'GET', "/infant-development-reports?academic_year={$s['year']->public_id}")->assertOk()->assertJsonPath('meta.total', 2);
    $rows = infDevReads($s);
    expect($rows)->toHaveCount(3)
        ->and(json_encode($rows))->toContain('inf_development_report')->not->toContain('reservado')->not->toContain('Alfa')
        ->and(Alum::audit($s['tenant'], 'infant_group', 'read'))->toHaveCount(2);

    Inf::send($s, 'GET', "/infant-development-reports/{$mine}")->assertOk();
    expect(infDevReads($s))->toHaveCount(4);

    config(['inf.read_rate_limit' => 2]);
    $teacher = $s['teacherB'];
    Inf::send($s, 'GET', "/infant-development-reports/{$mine}", [], $teacher)->assertNotFound();
    Inf::send($s, 'GET', "/infant-development-reports/{$mine}", [], $teacher)->assertNotFound();
    Inf::send($s, 'GET', "/infant-development-reports/{$mine}", [], $teacher)->assertStatus(429)->assertHeader('Retry-After');
    expect(infDevReads($s))->toHaveCount(4);
});

test('REQ-INF-002 INV-001: los informes e indicadores de un centro son 404 en otro', function (): void {
    $s = infDevWorld('inf-dev-tenant');
    $report = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    $b = infDevWorld('inf-dev-tenant-b');

    Inf::send($b, 'GET', "/infant-development-reports/{$report}")->assertNotFound();
    infDevPatch($b, $report, ['global_comment' => 'x'])->assertNotFound();
    Inf::send($b, 'DELETE', "/infant-development-reports/{$report}")->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-development-indicators/{$s['indicator']}", ['position' => 2])->assertNotFound();
    Inf::send($b, 'DELETE', "/infant-development-indicators/{$s['indicator']}")->assertNotFound();
    infDevCreate($b, $s['a'])->assertNotFound();
});
