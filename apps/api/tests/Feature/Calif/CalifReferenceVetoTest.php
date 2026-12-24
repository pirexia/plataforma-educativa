<?php

use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadPeriodHelpers as Periods;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001 (1.16-a T2), RN-CALIF-14, RN-CALIF-17, RN-CALIF-29, CA-CALIF-004, CA-CALIF-006, CA-CALIF-020, RN-CURSO-60,
// INV-001, INV-015: los vetos de `calif` sobre la estructura de `acad`, por los endpoints reales de `acad`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return list<string> dependientes del `409 has_dependents` */
function califDependents(TestResponse $response): array
{
    return $response->assertStatus(409)->json('errors.dependents.0.params.dependents');
}

test('CA-CALIF-004 RN-CALIF-14: un período lectivo referenciado no se borra ni cambia de tipo; las fechas sí cambian', function (): void {
    $s = Calif::world('calif-veto-period');
    $period = Periods::post($s['tenant'], $s['admin'], Periods::body($s['api']['level']))->assertCreated()->json('public_id');
    Calif::as($s, fn () => Calif::period($s, ['kind' => 'parcial', 'academic_period_id' => Api::row($s['tenant'], 'academic_periods', $period)->id]));

    expect(califDependents(Tt::send($s['tenant'], $s['admin'], 'DELETE', "/academic-periods/{$period}")))->toBe(['evaluation_periods'])
        ->and(califDependents(Periods::patch($s['tenant'], $s['admin'], $period, ['period_type' => 'cuatrimestre'])))->toBe(['evaluation_periods']);
    Periods::patch($s['tenant'], $s['admin'], $period, ['ends_on' => '2026-12-21'])->assertOk();
});

test('CA-CALIF-006 RN-CALIF-17: una escala asignada o con calificaciones no se borra ni cambia sus números; el nombre sí', function (): void {
    $s = Calif::world('calif-veto-scale');
    $path = "/grading-scales/{$s['scale']}";
    $send = fn (string $method, array $body = []) => Tt::send($s['tenant'], $s['admin'], $method, $path, $body);

    expect(califDependents($send('DELETE')))->toBe(['grading_scale_assignments'])
        ->and(califDependents($send('PATCH', ['passing_min_value' => '6'])))->toBe(['grading_scale_assignments']);
    $send('PATCH', ['name_translations' => ['es-ES' => 'Otro nombre']])->assertOk();

    // Sin asignación pero con una nota viva, sigue en uso.
    Calif::grade($s, 'A', $s['enrollments'][0], 'mat');
    Calif::as($s, fn () => GradingScaleAssignment::query()->findOrFail($s['assignment']->id)->delete());

    expect(califDependents($send('DELETE')))->toBe(['grades'])
        ->and(califDependents($send('PATCH', ['max_value' => 20])))->toBe(['grades']);
});

test('CA-CALIF-020 RN-CALIF-29: un grupo con evaluaciones de grupo vivas no se borra', function (): void {
    $s = Calif::world('calif-veto-group');

    expect(califDependents(Tt::send($s['tenant'], $s['admin'], 'DELETE', "/groups/{$s['groupB']}")))->toContain('group_evaluations');
});

test('CA-CALIF-020 RN-CALIF-29: una asignatura con calificaciones no se quita de su grupo ni se borra; en otro grupo sin notas sí se quita', function (): void {
    $s = Calif::world('calif-veto-subject');
    $grade = Calif::grade($s, 'A', $s['enrollments'][0], 'mat');
    $subjects = fn (string $group, array $list) => Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$group}/subjects", ['subjects' => $list]);
    // Sin asignaciones docentes, para que solo decida el veto.
    Calif::as($s, fn () => DB::table('teaching_assignments')->update(['deleted_at' => now()]));

    expect(califDependents($subjects($s['api']['group'], [$s['len']])))->toBe(['grades']);
    $subjects($s['groupB'], [])->assertOk();
    expect(califDependents(Tt::send($s['tenant'], $s['admin'], 'DELETE', "/subjects/{$s['api']['subject']}")))->toContain('grades');

    Calif::as($s, fn () => Grade::query()->findOrFail($grade->id)->delete());
    $subjects($s['api']['group'], [$s['len']])->assertOk();
});

test('RN-CALIF-38 (issue #897): una etapa con período de evaluación o asignación vivos y una asignatura con asignación propia no se borran; retirarla del grupo sí', function (): void {
    $s = Calif::config('calif-veto-897');
    $send = fn (string $method, string $path, array $body = []) => Tt::send($s['tenant'], $s['admin'], $method, $path, $body);
    $level = Api::level($s['tenant'], $s['admin'], $s['year'], 'BAC');
    $course = $send('POST', '/courses', ['education_level' => $level, 'code' => '1BAC', 'name_translations' => ['es-ES' => 'Primero']])->assertCreated()->json('public_id');
    $subject = $send('POST', '/subjects', ['course' => $course, 'code' => 'FIL', 'name_translations' => ['es-ES' => 'Filosofía']])->assertCreated()->json('public_id');

    $assignment = $send('POST', '/grading-scale-assignments', ['education_level' => $level, 'subject' => $subject, 'grading_scale' => $s['scale']])->assertCreated()->json('public_id');
    expect(califDependents($send('DELETE', "/subjects/{$subject}")))->toBe(['grading_scale_assignments']);

    $group = $send('POST', '/groups', ['course' => $course, 'code' => 'A', 'name' => 'Grupo'])->assertCreated()->json('public_id');
    $send('PUT', "/groups/{$group}/subjects", ['subjects' => [$subject]])->assertOk();
    $send('PUT', "/groups/{$group}/subjects", ['subjects' => []])->assertOk();
    $send('DELETE', "/groups/{$group}")->assertNoContent();
    $send('DELETE', "/grading-scale-assignments/{$assignment}")->assertNoContent();
    $send('DELETE', "/subjects/{$subject}")->assertNoContent();
    $send('DELETE', "/courses/{$course}")->assertNoContent();

    $period = $send('POST', '/evaluation-periods', Calif::periodBody($s, ['education_level' => $level]))->assertCreated()->json('public_id');
    $default = $send('POST', '/grading-scale-assignments', ['education_level' => $level, 'grading_scale' => $s['scale']])->assertCreated()->json('public_id');
    expect(califDependents($send('DELETE', "/education-levels/{$level}")))->toEqualCanonicalizing(['evaluation_periods', 'grading_scale_assignments']);

    $send('DELETE', "/evaluation-periods/{$period}")->assertNoContent();
    $send('DELETE', "/grading-scale-assignments/{$default}")->assertNoContent();
    $send('DELETE', "/education-levels/{$level}")->assertNoContent();
});

test('CA-CALIF-109 RN-CALIF-75: una etapa con catálogo de competencias vivo no se borra; sin él, sí', function (): void {
    $s = Calif::config('calif-veto-comp-level');
    $level = Api::level($s['tenant'], $s['admin'], $s['year'], 'BAC');
    $delete = fn (): TestResponse => Tt::send($s['tenant'], $s['admin'], 'DELETE', "/education-levels/{$level}");
    $levelId = (int) Api::row($s['tenant'], 'education_levels', $level)->id;
    $catalog = Calif::as($s, fn () => CompetencyCatalog::create(['academic_year_id' => $s['year']->id, 'education_level_id' => $levelId]));

    expect(califDependents($delete()))->toBe(['competency_catalogs']);

    Calif::as($s, fn () => CompetencyCatalog::query()->findOrFail($catalog->id)->delete());
    $delete()->assertNoContent();
});

test('CA-CALIF-109 RN-CALIF-75: una escala asignada a un catálogo no se borra ni se altera; el nombre sí', function (): void {
    $s = Calif::config('calif-veto-comp-scale');
    $scale = Scales::create($s['tenant'], $s['admin'], Scales::qualitative($s['year']->public_id));
    $path = "/grading-scales/{$scale['public_id']}";
    $send = fn (string $method, array $body = []) => Tt::send($s['tenant'], $s['admin'], $method, $path, $body);
    $catalog = Calif::as($s, fn () => CompetencyCatalog::create([
        'academic_year_id' => $s['year']->id,
        'education_level_id' => Api::row($s['tenant'], 'education_levels', $s['api']['level'])->id,
        'grading_scale_id' => Api::row($s['tenant'], 'grading_scales', $scale['public_id'])->id,
    ]));
    $keep = array_map(fn (array $v): array => ['public_id' => $v['public_id']], array_slice($scale['values'], 1));

    expect(califDependents($send('DELETE')))->toBe(['competency_catalogs'])
        ->and(califDependents($send('PATCH', ['values' => $keep])))->toBe(['competency_catalogs']);
    $send('PATCH', ['name_translations' => ['es-ES' => 'Otro nombre']])->assertOk();

    Calif::as($s, fn () => CompetencyCatalog::query()->findOrFail($catalog->id)->delete());
    $send('DELETE')->assertNoContent();
});
