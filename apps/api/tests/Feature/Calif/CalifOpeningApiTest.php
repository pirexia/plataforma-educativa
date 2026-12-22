<?php

use App\Models\ModuleSubscription;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001 (1.16-a T3a), api.md §1, §2 (apertura), RN-CALIF-01, -05, -20, -21, CA-CALIF-010, permisos.md §2,
// RMOD-009, INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array{0: array<string, mixed>, 1: string} mundo con escala de etapa y un período final */
function califOpening(string $slug): array
{
    $s = Calif::config($slug);
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s))->assertCreated();

    return [$s, Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id')];
}

test('CA-CALIF-010 RN-CALIF-20 RN-CALIF-21: abrir para todos dos veces deja una evaluación abierta por grupo de la etapa y la segunda no escribe ni audita', function (): void {
    [$s, $period] = califOpening('calif-api-open');

    $first = Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['all' => true])->assertOk()
        ->assertJsonPath('meta.created', 3)->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.status', 'abierta')->assertJsonPath('data.0.evaluation_period', $period)->assertJsonPath('data.0.published_at', null);

    expect(collect($first->json('data'))->pluck('group')->sort()->values()->all())->toBe(collect([$s['api']['group'], $s['groupB'], $s['group2']])->sort()->values()->all());

    $audits = Scales::audit($s['tenant'], 'group_evaluation')->count();

    $second = Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['all' => true])->assertOk()->assertJsonPath('meta.created', 0)->assertJsonCount(3, 'data');

    expect($second->json('data'))->toBe($first->json('data'))
        ->and(Tt::count($s['tenant'], 'group_evaluations', false))->toBe(3)
        ->and($audits)->toBe(3)
        ->and(Scales::audit($s['tenant'], 'group_evaluation')->count())->toBe(3);
});

test('RN-CALIF-20 RN-CALIF-21: sin escala de etapa 409; grupo de otra etapa o inexistente 422; el cuerpo exige groups o all', function (): void {
    $s = Calif::config('calif-api-open-errors');
    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id');
    $path = "/evaluation-periods/{$period}/group-evaluations";

    Calif::send($s, 'POST', $path, ['all' => true])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_not_assigned');
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s))->assertCreated();

    $other = Api::level($s['tenant'], $s['admin'], $s['year'], 'BAC');
    $course = Calif::send($s, 'POST', '/courses', ['education_level' => $other, 'code' => '1BAC', 'name_translations' => ['es-ES' => 'Primero']])->assertCreated()->json('public_id');
    $foreign = Calif::send($s, 'POST', '/groups', ['course' => $course, 'code' => 'A', 'name' => 'Grupo'])->assertCreated()->json('public_id');

    $response = Calif::send($s, 'POST', $path, ['groups' => [$s['api']['group'], $foreign, '01ZZZZZZZZZZZZZZZZZZZZZZZZ']])->assertStatus(422);

    expect(Scales::errorCode($response, 'groups.1'))->toBe('calif.validation.group_not_in_level')
        ->and(Scales::errorCode($response, 'groups.2'))->toBe('calif.validation.parent_not_found');

    foreach ([[], ['groups' => []], ['all' => false], ['all' => true, 'groups' => [$s['api']['group']]]] as $body) {
        Calif::send($s, 'POST', $path, $body)->assertStatus(422);
    }

    expect(Tt::count($s['tenant'], 'group_evaluations', false))->toBe(0);
});

test('CA-CALIF-010 INV-002 RMOD-009: los diez endpoints deniegan sin permiso y sin el módulo contratado', function (): void {
    [$s, $period] = califOpening('calif-api-403');
    $nobody = Api::userWithScopes($s['tenant'], $s['admin'], 'sinpermiso', ['calificacion.leer' => 'todos']);
    $assignment = Calif::send($s, 'GET', '/grading-scale-assignments')->json('data.0.public_id');
    $routes = califRoutes($period, $assignment);

    expect($routes)->toHaveCount(10);

    foreach ($routes as [$method, $path]) {
        Calif::send($s, $method, $path, [], $nobody)->assertForbidden();
    }

    app(TenantContext::class)->runFor($s['tenant']->id, function (): void {
        ModuleSubscription::on('pgsql_platform')->where('module_code', 'calif')->update(['enabled' => false]);
        Cache::forget('modules:calif:enabled');
    });
    app()->forgetScopedInstances();

    foreach ($routes as [$method, $path]) {
        Calif::send($s, $method, $path)->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
    }
});

/** @return list<array{0: string, 1: string}> */
function califRoutes(string $period, string $assignment): array
{
    return [
        ['GET', '/evaluation-periods'],
        ['POST', '/evaluation-periods'],
        ['GET', "/evaluation-periods/{$period}"],
        ['PATCH', "/evaluation-periods/{$period}"],
        ['DELETE', "/evaluation-periods/{$period}"],
        ['GET', '/grading-scale-assignments'],
        ['POST', '/grading-scale-assignments'],
        ['PATCH', "/grading-scale-assignments/{$assignment}"],
        ['DELETE', "/grading-scale-assignments/{$assignment}"],
        ['POST', "/evaluation-periods/{$period}/group-evaluations"],
    ];
}

test('INV-001 RN-CALIF-05: desde otro centro no se ve, cambia, cuenta ni referencia nada', function (): void {
    [$a, $period] = califOpening('calif-api-tenant-a');
    $assignment = Calif::send($a, 'GET', '/grading-scale-assignments')->json('data.0.public_id');
    $b = Calif::config('calif-api-tenant-b');

    Calif::send($b, 'GET', '/evaluation-periods')->assertOk()->assertJsonPath('meta.total', 0);
    Calif::send($b, 'GET', '/grading-scale-assignments')->assertOk()->assertJsonPath('meta.total', 0);
    Calif::send($b, 'GET', "/evaluation-periods/{$period}")->assertNotFound();
    Calif::send($b, 'PATCH', "/evaluation-periods/{$period}", ['position' => 9])->assertNotFound();
    Calif::send($b, 'DELETE', "/evaluation-periods/{$period}")->assertNotFound();
    Calif::send($b, 'PATCH', "/grading-scale-assignments/{$assignment}", ['grading_scale' => $b['scale']])->assertNotFound();
    Calif::send($b, 'DELETE', "/grading-scale-assignments/{$assignment}")->assertNotFound();
    Calif::send($b, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['all' => true])->assertNotFound();

    foreach ([
        ['/evaluation-periods', Calif::periodBody($b, ['education_level' => $a['api']['level']]), 'education_level'],
        ['/evaluation-periods', Calif::periodBody($b, ['kind' => 'parcial', 'academic_period' => $a['t1']]), 'academic_period'],
        ['/grading-scale-assignments', Calif::assignmentBody($b, ['grading_scale' => $a['scale']]), 'grading_scale'],
        ['/grading-scale-assignments', Calif::assignmentBody($b, ['subject' => $a['api']['subject']]), 'subject'],
    ] as [$path, $body, $field]) {
        $response = Calif::send($b, 'POST', $path, $body)->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe('calif.validation.parent_not_found');
    }

    Calif::send($b, 'POST', '/grading-scale-assignments', Calif::assignmentBody($b))->assertCreated();
    $own = Calif::send($b, 'POST', '/evaluation-periods', Calif::periodBody($b))->assertCreated()->json('public_id');
    $response = Calif::send($b, 'POST', "/evaluation-periods/{$own}/group-evaluations", ['groups' => [$a['api']['group']]])->assertStatus(422);

    expect(Scales::errorCode($response, 'groups.0'))->toBe('calif.validation.parent_not_found');
});

test('RN-CALIF-01 RN-CURSO-25: un curso cerrado es 404 sin curso_historico.leer y 409 al escribir con él', function (): void {
    [$s, $period] = califOpening('calif-api-closed');
    $perms = ['configuracion_evaluacion.leer' => 'todos', 'configuracion_evaluacion.actualizar' => 'todos', 'configuracion_evaluacion.eliminar' => 'todos', 'evaluacion.crear' => 'todos'];
    $user = Api::userWithScopes($s['tenant'], $s['admin'], 'sinhistorico', $perms);
    $path = "/evaluation-periods?academic_year={$s['year']->public_id}";

    En::closeYear($s, $s['year']);

    Calif::send($s, 'GET', $path, [], $user)->assertNotFound();
    Calif::send($s, 'GET', "/grading-scale-assignments?academic_year={$s['year']->public_id}", [], $user)->assertNotFound();
    Calif::send($s, 'GET', "/evaluation-periods/{$period}", [], $user)->assertNotFound();
    Calif::send($s, 'PATCH', "/evaluation-periods/{$period}", ['position' => 2], $user)->assertNotFound();
    Calif::send($s, 'GET', $path)->assertOk();
    Calif::send($s, 'PATCH', "/evaluation-periods/{$period}", ['position' => 2])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    Calif::send($s, 'DELETE', "/evaluation-periods/{$period}")->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
    Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['all' => true])->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
});

test('REQ-CALIF-001 api.md §1: las escrituras tienen límite de tasa por usuario', function (): void {
    config(['calif.write_rate_limit.attempts' => 1]);
    $s = Calif::config('calif-api-rate');

    Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated();
    Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertStatus(429)->assertHeader('Retry-After');
    Calif::send($s, 'GET', '/evaluation-periods')->assertOk();
});

test('RN-CALIF-03: un grupo de otro curso académico, aunque el actor pueda leerlo, es 422 parent_not_found y no abre nada', function (): void {
    [$s, $period] = califOpening('calif-api-otheryear');
    $other = En::planningYear($s);
    $foreign = Calif::send($s, 'POST', '/groups', ['course' => $other['api']['course'], 'code' => 'Z', 'name' => 'Grupo'])->assertCreated()->json('public_id');

    $response = Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['groups' => [$s['api']['group'], $foreign]])->assertStatus(422);

    expect(Scales::errorCode($response, 'groups.1'))->toBe('calif.validation.parent_not_found')
        ->and(Tt::count($s['tenant'], 'group_evaluations', false))->toBe(0);
});
