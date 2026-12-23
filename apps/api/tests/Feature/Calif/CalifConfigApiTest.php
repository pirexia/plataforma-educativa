<?php

use App\Modules\Acad\Domain\Models\AcademicPeriod;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Curso\Domain\AcademicYearStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\CursoTestHelpers;

// REQ-CALIF-001 (1.16-a T3a), api.md §2 (períodos de evaluación y asignación de escalas), RN-CALIF-02, -03, -10 a -17,
// CA-CALIF-001 a -007, INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Una nota viva de la asignatura del mundo en el grupo A, con la escala indicada. */
function califGradeInUse(array $s, string $evaluationPublicId, string $subject, string $scale): Grade
{
    $enrollment = Calif::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0)));
    $id = fn (string $table, string $publicId): int => (int) Calif::as($s, fn () => DB::table($table)->where('public_id', $publicId)->value('id'));

    return Calif::as($s, fn (): Grade => Grade::create([
        'academic_year_id' => $s['year']->id,
        'group_evaluation_id' => $id('group_evaluations', $evaluationPublicId),
        'enrollment_id' => $enrollment->id,
        'subject_id' => $id('subjects', $subject),
        'grading_scale_id' => $id('grading_scales', $scale),
        'numeric_value' => '7.50',
    ]));
}

test('CA-CALIF-001 RN-CALIF-10 RN-CALIF-12: crear un período parcial hereda el curso de la etapa y audita el nombre por idioma', function (): void {
    $s = Calif::config('calif-api-period');

    $created = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, ['kind' => 'parcial', 'academic_period' => $s['t1'], 'name_translations' => ['es-ES' => 'Primera']]))
        ->assertCreated()
        ->assertJsonPath('academic_year', $s['year']->public_id)
        ->assertJsonPath('academic_period', $s['t1'])
        ->assertJsonPath('education_level', $s['api']['level'])
        ->assertJsonPath('position', 1)
        ->assertJsonPath('name', 'Primera');

    $audit = Scales::audit($s['tenant'], 'evaluation_period', 'created');

    expect($audit)->toHaveCount(1)->and(json_encode($audit[0]->changes))->toContain('es-ES')->toContain('Primera');

    Calif::send($s, 'GET', "/evaluation-periods?education_level={$s['api']['level']}")->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.public_id', $created->json('public_id'));
    Calif::send($s, 'GET', '/evaluation-periods?education_level=01ZZZZZZZZZZZZZZZZZZZZZZZZ')->assertOk()->assertJsonPath('meta.total', 0);
    Calif::send($s, 'PATCH', "/evaluation-periods/{$created->json('public_id')}", ['position' => 3, 'name_translations' => ['es-ES' => 'Primera evaluación']])
        ->assertOk()->assertJsonPath('position', 3)->assertJsonPath('name_translations.es-ES', 'Primera evaluación')->assertJsonPath('name', 'Primera evaluación');
});

test('CA-CALIF-002 RN-CALIF-02 RN-CALIF-10: período lectivo de otra etapa, final con período lectivo, tipo inválido o curso en el cuerpo son 422 y no escriben', function (): void {
    $s = Calif::config('calif-api-period-422');
    $other = AcadApiHelpers::level($s['tenant'], $s['admin'], $s['year'], 'BAC');
    $foreign = Calif::send($s, 'POST', '/academic-periods', ['education_level' => $other, 'period_type' => 'trimestre', 'name_translations' => ['es-ES' => 'Otro'], 'starts_on' => '2026-09-08', 'ends_on' => '2026-12-18'])->assertCreated()->json('public_id');

    $cases = [
        [['kind' => 'parcial', 'academic_period' => $foreign], 'academic_period', 'calif.validation.academic_period_required'],
        [['kind' => 'parcial'], 'academic_period', 'calif.validation.academic_period_required'],
        [['academic_period' => $s['t1']], 'academic_period', 'calif.validation.not_applicable'],
        [['kind' => 'trimestral'], 'kind', 'calif.validation.kind_invalid'],
        [['academic_year' => $s['year']->public_id], 'academic_year', 'calif.validation.academic_year_not_allowed'],
        [['education_level' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'education_level', 'calif.validation.parent_not_found'],
        [['kind' => 'parcial', 'academic_period' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'academic_period', 'calif.validation.parent_not_found'],
    ];

    foreach ($cases as [$overrides, $field, $code]) {
        $response = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, $overrides))->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe($code);
    }

    expect(Tt::count($s['tenant'], 'evaluation_periods', false))->toBe(0);

    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id');

    foreach (['kind' => 'extraordinaria', 'education_level' => $other, 'academic_period' => $s['t1']] as $field => $value) {
        $response = Calif::send($s, 'PATCH', "/evaluation-periods/{$period}", [$field => $value])->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe('calif.validation.parent_immutable');
    }
});

test('CA-CALIF-003 RN-CALIF-11: un solo período por período lectivo y un solo final por etapa', function (): void {
    $s = Calif::config('calif-api-unique');
    $parcial = ['kind' => 'parcial', 'academic_period' => $s['t1']];
    Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, $parcial))->assertCreated();
    Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated();

    foreach ([$parcial, []] as $overrides) {
        $response = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, $overrides))->assertStatus(422);
        expect(Scales::errorCode($response, 'kind'))->toBe('calif.validation.evaluation_period_exists');
    }

    Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, ['kind' => 'parcial', 'academic_period' => $s['t2']]))->assertCreated()->assertJsonPath('position', 3);
});

test('CA-CALIF-004 RN-CALIF-14: el período lectivo referenciado no se borra en acad', function (): void {
    $s = Calif::config('calif-api-veto');
    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s, ['kind' => 'parcial', 'academic_period' => $s['t1']]))->assertCreated()->json('public_id');

    Calif::send($s, 'DELETE', "/academic-periods/{$s['t1']}")->assertStatus(409);
    Calif::send($s, 'DELETE', "/evaluation-periods/{$period}")->assertNoContent();
    Calif::send($s, 'DELETE', "/academic-periods/{$s['t1']}")->assertNoContent();

    expect(Calif::as($s, fn () => AcademicPeriod::query()->where('public_id', $s['t1'])->exists()))->toBeFalse()
        ->and(Scales::audit($s['tenant'], 'evaluation_period', 'deleted'))->toHaveCount(1);
});

test('RN-CALIF-13: un período con evaluaciones de grupo no se borra', function (): void {
    $s = Calif::config('calif-api-has-dependents');
    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s))->assertCreated();
    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id');
    Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['all' => true])->assertOk();

    Calif::send($s, 'DELETE', "/evaluation-periods/{$period}")->assertStatus(409)
        ->assertJsonPath('errors.dependents.0.code', 'calif.conflict.has_dependents')
        ->assertJsonPath('errors.dependents.0.params.dependents', ['group_evaluations']);
});

test('CA-CALIF-006 CA-CALIF-007 RN-CALIF-15 RN-CALIF-16 RN-CALIF-17: asignación de escalas, unicidad y escala en uso', function (): void {
    $s = Calif::config('calif-api-scale');
    $second = Calif::send($s, 'POST', '/grading-scales', Scales::numeric($s['year']->public_id, ['code' => 'NUM2']))->assertCreated()->json('public_id');

    $default = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s))->assertCreated()
        ->assertJsonPath('subject', null)->assertJsonPath('grading_scale', $s['scale'])->json('public_id');
    $own = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['api']['subject']]))->assertCreated()
        ->assertJsonPath('subject', $s['api']['subject'])->json('public_id');

    foreach ([[], ['subject' => $s['api']['subject']]] as $overrides) {
        $response = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, $overrides))->assertStatus(422);
        expect(Scales::errorCode($response, 'subject'))->toBe('calif.validation.assignment_exists');
    }

    $other = AcadApiHelpers::level($s['tenant'], $s['admin'], $s['year'], 'BAC');
    $response = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['education_level' => $other, 'subject' => $s['api']['subject']]))->assertStatus(422);
    expect(Scales::errorCode($response, 'subject'))->toBe('calif.validation.subject_not_in_level');

    Calif::send($s, 'GET', "/grading-scale-assignments?subject={$s['api']['subject']}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.public_id', $own);
    Calif::send($s, 'GET', '/grading-scale-assignments')->assertOk()->assertJsonPath('meta.total', 2);
    Calif::send($s, 'PATCH', "/grading-scale-assignments/{$own}", ['grading_scale' => $second])->assertOk()->assertJsonPath('grading_scale', $second);
    Calif::send($s, 'PATCH', "/grading-scale-assignments/{$own}", ['grading_scale' => $s['scale']])->assertOk();

    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id');
    $evaluation = collect(Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['groups' => [$s['api']['group']]])->assertOk()->json('data'))->first()['public_id'];
    Calif::send($s, 'PUT', "/groups/{$s['api']['group']}/subjects", ['subjects' => [$s['api']['subject']]])->assertOk();
    califGradeInUse($s, $evaluation, $s['api']['subject'], $s['scale']);

    // La nota es de la asignatura con escala propia: la propia está en uso; la de etapa, no.
    Calif::send($s, 'PATCH', "/grading-scale-assignments/{$own}", ['grading_scale' => $second])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');
    Calif::send($s, 'DELETE', "/grading-scale-assignments/{$own}")->assertStatus(409);
    Calif::send($s, 'PATCH', "/grading-scale-assignments/{$own}", ['grading_scale' => $s['scale']])->assertOk();
    Calif::send($s, 'PATCH', "/grading-scales/{$s['scale']}", ['passing_min_value' => 6])->assertStatus(409);
    Calif::send($s, 'PATCH', "/grading-scales/{$s['scale']}", ['name_translations' => ['es-ES' => 'Otro nombre']])->assertOk();
    Calif::send($s, 'DELETE', "/grading-scale-assignments/{$default}")->assertNoContent();

    expect(Scales::audit($s['tenant'], 'grading_scale_assignment', 'created'))->toHaveCount(2)
        ->and(Scales::audit($s['tenant'], 'grading_scale_assignment', 'deleted'))->toHaveCount(1);
});

test('CA-CALIF-006 RN-CALIF-16: la escala de la etapa está en uso por las asignaturas sin escala propia', function (): void {
    $s = Calif::config('calif-api-scale-default');
    $default = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s))->assertCreated()->json('public_id');
    $period = Calif::send($s, 'POST', '/evaluation-periods', Calif::periodBody($s))->assertCreated()->json('public_id');
    $evaluation = Calif::send($s, 'POST', "/evaluation-periods/{$period}/group-evaluations", ['groups' => [$s['api']['group']]])->assertOk()->json('data.0.public_id');
    Calif::send($s, 'PUT', "/groups/{$s['api']['group']}/subjects", ['subjects' => [$s['api']['subject']]])->assertOk();
    califGradeInUse($s, $evaluation, $s['api']['subject'], $s['scale']);

    Calif::send($s, 'DELETE', "/grading-scale-assignments/{$default}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.scale_in_use');
});

test('CA-CALIF-007 RN-CALIF-03: una escala de otro curso académico es parent_not_found', function (): void {
    $s = Calif::config('calif-api-scale-year');
    $next = CursoTestHelpers::year($s['tenant'], '2027-2028', AcademicYearStatus::Planificacion, '2027-09-01', '2028-06-30');
    $foreign = Calif::send($s, 'POST', '/grading-scales', Scales::numeric($next->public_id))->assertCreated()->json('public_id');

    $response = Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['grading_scale' => $foreign]))->assertStatus(422);

    expect(Scales::errorCode($response, 'grading_scale'))->toBe('calif.validation.parent_not_found');
});

test('#977 RN-CALIF-38: el alta de una asignación bloquea la asignatura para que no se borre a la vez', function (): void {
    $s = Calif::config('calif-api-977');
    $locks = [];
    DB::listen(function ($query) use (&$locks): void {
        if (str_contains($query->sql, 'from "subjects"') && str_contains($query->sql, 'for share')) {
            $locks[] = $query->sql;
        }
    });

    Calif::send($s, 'POST', '/grading-scale-assignments', Calif::assignmentBody($s, ['subject' => $s['api']['subject']]))->assertCreated();

    expect($locks)->not->toBeEmpty();
});
