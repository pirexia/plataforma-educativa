<?php

use App\Models\Role;
use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CursoTestHelpers;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\InfReportHelpers as Rep;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-002 (1.18-c, tramo 3), funcional.md §12.3 y §13.4, api.md §3.2: flujo del informe y lectura de la familia.
// CA-INF-043 a -050, -053, -059, -111; INV-001, INV-002, INV-003, INV-010, INV-015.

require_once __DIR__.'/../../Support/InfReportApiFunctions.php';

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** El mundo de la redacción más dirección y familia del alumno de A. */
function infFlowWorld(string $slug): array
{
    $s = infDevWorld($slug);
    $director = ['informe_desarrollo.leer' => 'todos', 'informe_desarrollo.actualizar' => 'todos', 'informe_desarrollo.aprobar' => 'todos',
        'informe_desarrollo.publicar' => 'todos', 'informe_desarrollo.eliminar' => 'todos'];
    $s['director'] = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'direccion_informes', $director);
    $s['director2'] = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'direccion_informes_2', $director);

    return $s;
}

function infFlowDraft(array $s, string $enrollment, ?User $teacher = null, array $body = []): string
{
    $report = infDevCreate($s, $enrollment, $teacher ?? $s['teacherA'], $body)->assertCreated()->json('public_id');
    infDevPatch($s, $report, [
        'ratings' => [['indicator' => $s['indicator'], 'scale_value' => $s['values'][2]]],
        'area_notes' => array_map(static fn (string $area): array => ['area' => $area, 'observation' => "Observación ficticia {$area}"], ['armonia', 'entorno', 'comunicacion']),
    ], $teacher ?? $s['teacherA'])->assertOk();

    return $report;
}

function infFlow(array $s, string $report, string $action, ?User $user = null, array $body = []): TestResponse
{
    return Inf::send($s, 'POST', "/infant-development-reports/{$report}/{$action}", $body, $user);
}

/** Redacta, envía, valida y publica. */
function infFlowPublished(array $s, string $enrollment): string
{
    $report = infFlowDraft($s, $enrollment);
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $report, 'validation', $s['director'])->assertOk();
    infFlow($s, $report, 'publication', $s['director'])->assertOk();

    return $report;
}

function infFlowStatus(array $s, string $report): string
{
    return Rep::in($s, fn (): string => DevelopmentReport::query()->where('public_id', $report)->value('status'));
}

test('CA-INF-043 RN-INF-46: sin observación en alguna de las tres áreas el envío es 422 y el informe sigue en borrador', function (): void {
    $s = infFlowWorld('inf-flow-notes');
    $report = infFlowDraft($s, $s['a']);
    infDevPatch($s, $report, ['area_notes' => [['area' => 'entorno', 'observation' => null]]], $s['teacherA'])->assertOk();

    expect(infDevCode(infFlow($s, $report, 'submission', $s['teacherA']), 'area_notes'))->toBe('inf.validation.area_notes_incomplete')
        ->and(infFlowStatus($s, $report))->toBe('borrador');
});

test('CA-INF-044 CA-INF-045 CA-INF-059 RN-INF-47: ni quien redactó ni quien envió validan; devolver exige motivo y vale también desde validado', function (): void {
    $s = infFlowWorld('inf-flow-validate');
    $report = infFlowDraft($s, $s['a']);
    infFlow($s, $report, 'submission', $s['director'])->assertOk()->assertJsonPath('status', 'pendiente_validacion');

    infFlow($s, $report, 'validation', $s['director'])->assertStatus(403)->assertJsonPath('detail', __('inf.forbidden.self_validation'));
    expect(infFlowStatus($s, $report))->toBe('pendiente_validacion');
    infDevPatch($s, $report, ['global_comment' => 'x'], $s['teacherA'])->assertStatus(409);

    infFlow($s, $report, 'validation', $s['director2'])->assertOk()->assertJsonPath('status', 'validado');

    expect(infDevCode(infFlow($s, $report, 'return', $s['director2'], ['reason' => '  ']), 'reason'))->toBe('inf.validation.reason_required')
        ->and(infDevCode(infFlow($s, $report, 'return', $s['director2'], ['reason' => str_repeat('a', 1001)]), 'reason'))->toBe('inf.validation.text_too_long');

    infFlow($s, $report, 'return', $s['director2'], ['reason' => 'Motivo ficticio'])->assertOk()
        ->assertJsonPath('status', 'borrador')->assertJsonPath('return_reason', 'Motivo ficticio')
        ->assertJsonPath('validated_by', null)->assertJsonPath('submitted_at', null);

    // Lo redactó la educadora A: aunque lo envíe otra persona, ella no lo valida.
    $teacher = $s['teacherA'];
    Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $teacher)->assertOk();
    infFlow($s, $report, 'submission', $s['director2'])->assertOk();
    infFlow($s, $report, 'validation', $s['director2'])->assertStatus(403);
    infFlow($s, $report, 'validation', $teacher)->assertStatus(403);
    infFlow($s, $report, 'validation', $s['director'])->assertOk()->assertJsonPath('return_reason', null);
});

test('CA-INF-045 RN-INF-47 #1149: quien escribe valoraciones, observaciones o comentario no valida, ni tras una devolución', function (array $body): void {
    $s = infFlowWorld('inf-flow-editors');
    $report = infFlowDraft($s, $s['a']);
    $body = $body === ['ratings'] ? ['ratings' => [['indicator' => $s['indicator'], 'scale_value' => $s['values'][1]]]] : $body;
    infDevPatch($s, $report, $body, $s['director'])->assertOk();
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $report, 'validation', $s['director'])->assertStatus(403)->assertJsonPath('detail', __('inf.forbidden.self_validation'));

    // La devolución borra `submitted_by`, pero no quién escribió.
    infFlow($s, $report, 'return', $s['director2'], ['reason' => 'Motivo ficticio'])->assertOk();
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $report, 'validation', $s['director'])->assertStatus(403);
    expect(infFlowStatus($s, $report))->toBe('pendiente_validacion');
    infFlow($s, $report, 'validation', $s['director2'])->assertOk()->assertJsonPath('status', 'validado');
})->with([
    'valoraciones' => [['ratings']],
    'observaciones' => [['area_notes' => [['area' => 'entorno', 'observation' => 'Observación ficticia']]]],
    'comentario' => [['global_comment' => 'Comentario ficticio']],
]);

test('CA-INF-045 RN-INF-47 RN-INF-49 #1149: en la rectificación no validan el autor ni los editores del contenido copiado', function (): void {
    $s = infFlowWorld('inf-flow-editors-copy');
    $third = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'direccion_informes_3', [
        'informe_desarrollo.leer' => 'todos', 'informe_desarrollo.aprobar' => 'todos',
    ]);
    $report = infFlowDraft($s, $s['a']);
    infDevPatch($s, $report, ['global_comment' => 'Comentario ficticio'], $s['director'])->assertOk();
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $report, 'validation', $s['director2'])->assertOk();
    infFlow($s, $report, 'publication', $s['director2'])->assertOk();

    // Rectifica `admin`: ni él es la educadora ni escribió la versión 1.
    $copy = infFlow($s, $report, 'rectification', $s['admin'])->assertCreated()->json('public_id');
    infFlow($s, $copy, 'submission', $s['director2'])->assertOk();

    foreach ([$s['teacherA'], $s['director'], $s['admin'], $s['director2']] as $user) {
        infFlow($s, $copy, 'validation', $user)->assertStatus(403);
    }

    infFlow($s, $copy, 'validation', $third)->assertOk()->assertJsonPath('status', 'validado');
});

test('REQ-INF-002 RN-INF-70 RN-CURSO-33 #1150: en un curso cerrado toda escritura de informes e indicadores es 409', function (): void {
    $s = infFlowWorld('inf-flow-closed');
    // Cada transición se intenta desde su estado de partida: así el 409 es del curso y no de la transición.
    $final = ['kind' => 'final_ciclo', 'period' => null];
    $draft = infFlowDraft($s, $s['a']);
    $pending = infFlowDraft($s, $s['a'], null, $final);
    infFlow($s, $pending, 'submission', $s['teacherA'])->assertOk();
    $validated = infFlowDraft($s, $s['b'], $s['teacherB']);
    infFlow($s, $validated, 'submission', $s['teacherB'])->assertOk();
    infFlow($s, $validated, 'validation', $s['director'])->assertOk();
    $published = infFlowDraft($s, $s['b'], $s['teacherB'], $final);
    infFlow($s, $published, 'submission', $s['teacherB'])->assertOk();
    infFlow($s, $published, 'validation', $s['director'])->assertOk();
    infFlow($s, $published, 'publication', $s['director'])->assertOk();
    // Sin valorar: borrar el valorado sería `409` por las valoraciones, no por el curso.
    $unused = infDevIndicator($s, ['position' => 2])->assertCreated()->json('public_id');
    $newcomer = Inf::enroll($s, $s['groupA'], 'Gamma');
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);

    Inf::send($s, 'GET', "/infant-development-reports/{$draft}")->assertOk();

    $writes = [
        ['PATCH', "/infant-development-reports/{$draft}", ['global_comment' => 'x']],
        ['DELETE', "/infant-development-reports/{$draft}", []],
        ['POST', "/infant-development-reports/{$draft}/submission", []],
        ['POST', "/infant-development-reports/{$pending}/validation", []],
        ['POST', "/infant-development-reports/{$pending}/return", ['reason' => 'x']],
        ['POST', "/infant-development-reports/{$validated}/publication", []],
        ['POST', "/infant-development-reports/{$published}/rectification", []],
        ['PATCH', "/infant-development-indicators/{$unused}", ['position' => 4]],
        ['DELETE', "/infant-development-indicators/{$unused}", []],
    ];

    foreach ($writes as [$method, $path, $body]) {
        $response = Inf::send($s, $method, $path, $body);
        expect([$method, $path, $response->status(), $response->json('type')])
            ->toBe([$method, $path, 409, 'urn:pge:error:academic-year-closed']);
    }

    foreach ([infDevCreate($s, $newcomer), infDevIndicator($s, ['position' => 3])] as $response) {
        $response->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    }
});

test('CA-INF-046 RN-INF-45: publicar sin validar y cualquier otra transición son 409 y no cambian nada', function (): void {
    $s = infFlowWorld('inf-flow-transitions');
    $report = infFlowDraft($s, $s['a']);
    $refused = function (string $action, User $user, array $body = []) use ($s, $report): void {
        infFlow($s, $report, $action, $user, $body)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_invalid_transition');
    };

    $refused('publication', $s['director']);
    $refused('validation', $s['director']);
    $refused('return', $s['director'], ['reason' => 'Motivo ficticio']);
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    $refused('publication', $s['director']);
    $refused('submission', $s['teacherA']);

    expect(infFlowStatus($s, $report))->toBe('pendiente_validacion');
});

test('CA-INF-049 CA-INF-050 CA-INF-053 RN-INF-49: el publicado es inmutable y la rectificación publicada lo sustituye', function (): void {
    $s = infFlowWorld('inf-flow-rectify');
    $report = infFlowDraft($s, $s['a']);
    infFlow($s, $report, 'rectification', $s['teacherA'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_not_rectifiable');
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $report, 'validation', $s['director'])->assertOk();
    $published = infFlow($s, $report, 'publication', $s['director'])->assertOk()->assertJsonPath('status', 'publicado');

    foreach (['authored_by', 'validated_by', 'published_by'] as $who) {
        expect($published->json("{$who}.display_name"))->not->toBeNull();
    }

    expect($published->json('published_at'))->not->toBeNull();

    infDevPatch($s, $report, ['global_comment' => 'x'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_immutable');
    Inf::send($s, 'DELETE', "/infant-development-reports/{$report}")->assertStatus(409);

    $copy = infFlow($s, $report, 'rectification', $s['teacherA'])->assertCreated()
        ->assertJsonPath('version', 2)->assertJsonPath('status', 'borrador')->assertJsonPath('supersedes.public_id', $report)
        ->assertJsonPath('areas.0.ratings.0.scale_value.label', 'Bien')
        ->assertJsonPath('areas.1.observation', 'Observación ficticia entorno')->json('public_id');
    infFlow($s, $report, 'rectification', $s['teacherA'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.report_not_rectifiable');

    infFlow($s, $copy, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $copy, 'validation', $s['director'])->assertOk();
    infFlow($s, $copy, 'publication', $s['director'])->assertOk();

    expect(infFlowStatus($s, $report))->toBe('sustituido');
    Inf::send($s, 'GET', "/infant-development-reports/{$report}")->assertOk()->assertJsonPath('superseded_by.public_id', $copy)
        ->assertJsonPath('versions.*.status', ['sustituido', 'publicado']);
    infFlow($s, $report, 'rectification', $s['teacherA'])->assertStatus(409);
    infDevPatch($s, $report, ['global_comment' => 'x'])->assertStatus(409);
});

test('CA-INF-051 INV-002: la educadora de otro grupo recibe 404 en todo el flujo y solo dirección valida y publica', function (): void {
    $s = infFlowWorld('inf-flow-scope');
    $report = infFlowDraft($s, $s['a']);

    infFlow($s, $report, 'submission', $s['teacherB'])->assertStatus(404);
    infFlow($s, $report, 'rectification', $s['teacherB'])->assertStatus(404);
    infFlow($s, $report, 'validation', $s['teacherA'])->assertStatus(403);
    infFlow($s, $report, 'return', $s['teacherA'], ['reason' => 'x'])->assertStatus(403);
    infFlow($s, $report, 'publication', $s['teacherA'])->assertStatus(403);

    $b = infFlowWorld('inf-flow-other');

    foreach (['submission', 'validation', 'return', 'publication', 'rectification'] as $action) {
        infFlow($b, $report, $action, $action === 'rectification' ? $b['admin'] : $b['director'], ['reason' => 'x'])->assertStatus(404);
    }

    expect(infFlowStatus($s, $report))->toBe('borrador');
});

/** Unidad familiar, tutor legal y vínculo con el alumno de esa matrícula; devuelve usuario, vínculo y `public_id` del alumno. */
function infFlowFamily(array $s, string $enrollment, ?User $user = null): array
{
    $ids = Rep::in($s, fn (): object => DB::table('enrollments as e')->join('students as st', 'st.id', '=', 'e.student_id')
        ->join('people as p', 'p.id', '=', 'st.person_id')->where('e.public_id', $enrollment)->first(['st.public_id as student', 'p.public_id as person']));
    $user ??= AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'padre_'.Str::lower(Str::random(6)), ['informe_desarrollo.leer' => 'unidad_familiar']);
    $person = Alum::person($s['tenant'], $ids->person);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U'.Str::random(5));
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $user, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');

    return ['user' => $user, 'link' => $link, 'student' => $ids->student];
}

function infFlowList(array $s, User $user, string $query = ''): TestResponse
{
    return Inf::send($s, 'GET', "/infant-development-reports?academic_year={$s['year']->public_id}{$query}", [], $user);
}

test('CA-INF-047 CA-INF-048 CA-INF-050 CA-INF-052 CA-INF-111 RN-INF-48: la familia solo ve el publicado vigente de su hijo', function (): void {
    $s = infFlowWorld('inf-flow-family');
    $family = infFlowFamily($s, $s['a']);
    $other = infFlowFamily($s, $s['b']);
    $report = infFlowDraft($s, $s['a']);

    $hidden = function () use ($s, $family, &$report): void {
        Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $family['user'])->assertNotFound();
        infFlowList($s, $family['user'])->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
        infFlowList($s, $family['user'], '&status=borrador&include_superseded=true')->assertOk()->assertJsonPath('meta.total', 0);
        infFlowList($s, $family['user'], "&student={$family['student']}")->assertOk()->assertJsonPath('meta.total', 0);
    };

    $hidden();
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    $hidden();
    infFlow($s, $report, 'validation', $s['director'])->assertOk();
    $hidden();
    infFlow($s, $report, 'publication', $s['director'])->assertOk();

    $before = count(infDevReads($s));
    $seen = Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $family['user'])->assertOk()
        ->assertJsonPath('status', 'publicado')->assertJsonPath('areas.0.ratings.0.scale_value.label', 'Bien');
    expect($seen->json())->not->toHaveKeys(['return_reason', 'validation_excluded', 'versions'])
        ->and($seen->json('published_by.display_name'))->not->toBeNull()
        ->and(infDevReads($s))->toHaveCount($before + 1);
    infFlowList($s, $family['user'])->assertOk()->assertJsonPath('meta.total', 1);
    expect(infFlowList($s, $family['user'])->json('data.0'))->not->toHaveKey('returned');
    Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $other['user'])->assertNotFound();
    infFlowList($s, $other['user'])->assertOk()->assertJsonPath('meta.total', 0);

    // Ninguna escritura para la familia.
    foreach (['submission', 'validation', 'return', 'publication', 'rectification'] as $action) {
        infFlow($s, $report, $action, $family['user'], ['reason' => 'x'])->assertStatus(403);
    }

    infDevPatch($s, $report, ['global_comment' => 'x'], $family['user'])->assertStatus(403);
    infDevCreate($s, $s['a'], $family['user'])->assertStatus(403);

    // La rectificación en curso no se ve; publicada, sustituye a la anterior.
    $copy = infFlow($s, $report, 'rectification', $s['teacherA'])->assertCreated()->json('public_id');
    Inf::send($s, 'GET', "/infant-development-reports/{$copy}", [], $family['user'])->assertNotFound();
    Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $family['user'])->assertOk()->assertJsonPath('superseded_by', null);
    infFlow($s, $copy, 'submission', $s['teacherA'])->assertOk();
    infFlow($s, $copy, 'validation', $s['director'])->assertOk();
    infFlow($s, $copy, 'publication', $s['director'])->assertOk();

    Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $family['user'])->assertNotFound();
    Inf::send($s, 'GET', "/infant-development-reports/{$copy}", [], $family['user'])->assertOk()->assertJsonPath('version', 2);
    expect(infFlowList($s, $family['user'])->json('data.*.public_id'))->toBe([$copy]);

    // La categoría `salud` restringida no quita el informe (CA-INF-111); la revocación, sí.
    Fam::call($s['tenant'], $s['admin'], 'patch', "/guardian-links/{$family['link']}", ['restricted_categories' => ['salud']])->assertOk();
    Inf::send($s, 'GET', "/infant-development-reports/{$copy}", [], $family['user'])->assertOk();
    Fam::call($s['tenant'], $s['admin'], 'post', "/guardian-links/{$family['link']}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    Inf::send($s, 'GET', "/infant-development-reports/{$copy}", [], $family['user'])->assertNotFound();
});

test('CA-INF-111 ADR-044: un docente que además es tutor legal ve los de su grupo y solo lo publicado de su hijo', function (): void {
    $s = infFlowWorld('inf-flow-union');
    $mine = infFlowDraft($s, $s['a']);
    $child = infFlowDraft($s, $s['b'], $s['teacherB']);
    $teacher = infDevTeacher($s, 'educadora_madre', $s['groupA']);
    Rep::in($s, fn () => $teacher->roles()->attach(Role::query()->where('code', 'tutor_legal')->value('id')));
    infFlowFamily($s, $s['b'], $teacher);

    Inf::send($s, 'GET', "/infant-development-reports/{$mine}", [], $teacher)->assertOk();
    Inf::send($s, 'GET', "/infant-development-reports/{$child}", [], $teacher)->assertNotFound();
    expect(infFlowList($s, $teacher)->json('data.*.public_id'))->toBe([$mine]);

    infFlow($s, $child, 'submission', $s['teacherB'])->assertOk();
    infFlow($s, $child, 'validation', $s['director'])->assertOk();
    infFlow($s, $child, 'publication', $s['director'])->assertOk();

    $seen = Inf::send($s, 'GET', "/infant-development-reports/{$child}", [], $teacher)->assertOk();
    expect($seen->json())->not->toHaveKeys(['return_reason', 'validation_excluded', 'versions'])
        ->and(infFlowList($s, $teacher)->json('data.*.public_id'))->toBe([$mine, $child]);
    // CA-INF-156: `returned` solo en la fila que alcanza como personal.
    $rows = collect(infFlowList($s, $teacher)->json('data'))->keyBy('public_id');
    expect($rows[$mine])->toHaveKey('returned')->and($rows[$child])->not->toHaveKey('returned');
    infFlow($s, $child, 'rectification', $teacher)->assertNotFound();
});

test('CA-INF-056: eliminado un borrador se puede crear otro del mismo período', function (): void {
    $s = infFlowWorld('inf-flow-recreate');
    $report = infFlowDraft($s, $s['a']);
    Inf::send($s, 'DELETE', "/infant-development-reports/{$report}")->assertNoContent();

    infDevCreate($s, $s['a'], $s['teacherA'])->assertCreated()->assertJsonPath('version', 1);
});

test('CA-INF-156 REQ-INF-002 RN-INF-47 #1149: la lista del personal marca el devuelto hasta que se reenvía y el detalle dice a quien pregunta si no puede validarlo, sin decir quién lo editó; la familia no recibe ninguno', function (): void {
    $s = infFlowWorld('inf-flow-156');
    $report = infFlowDraft($s, $s['a'], $s['teacherA']);
    $list = fn (User $user): array => Inf::send($s, 'GET', "/infant-development-reports?academic_year={$s['year']->public_id}", [], $user)->assertOk()->json('data.0');
    $detail = fn (User $user): array => Inf::send($s, 'GET', "/infant-development-reports/{$report}", [], $user)->assertOk()->json();

    expect($list($s['teacherA'])['returned'])->toBeFalse()
        ->and($detail($s['teacherA'])['validation_excluded'])->toBeTrue()
        ->and($detail($s['director'])['validation_excluded'])->toBeFalse();

    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk()->assertJsonPath('validation_excluded', true);
    expect($detail($s['director'])['validation_excluded'])->toBeFalse();
    infFlow($s, $report, 'return', $s['director'], ['reason' => 'Motivo ficticio'])->assertOk();
    expect($list($s['teacherA'])['returned'])->toBeTrue()
        ->and($list($s['director'])['returned'])->toBeTrue();

    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    expect($list($s['teacherA'])['returned'])->toBeFalse()
        ->and($detail($s['director']))->not->toHaveKeys(['content_editor_ids', 'submitted_by']);

    // Editar en el borrador excluye, también tras una devolución.
    infFlow($s, $report, 'return', $s['director'], ['reason' => 'Motivo ficticio'])->assertOk();
    infDevPatch($s, $report, ['global_comment' => 'Corregido por dirección'], $s['director'])->assertOk()->assertJsonPath('validation_excluded', true);
    infFlow($s, $report, 'submission', $s['teacherA'])->assertOk();
    expect($detail($s['director'])['validation_excluded'])->toBeTrue()
        ->and($detail($s['admin'])['validation_excluded'])->toBeFalse();
});
