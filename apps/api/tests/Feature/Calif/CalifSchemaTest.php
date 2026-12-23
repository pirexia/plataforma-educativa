<?php

use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001 (1.16-a T2), datos.md §1.1-§1.4, §3, §4, RN-CALIF-01, -07, -10, -11, -15, -20, -30, CA-CALIF-007, CA-CALIF-022,
// ADR-057, INV-001, INV-003, INV-015: restricciones del motor, disparador de curso cerrado y auditoría de las cuatro tablas.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** SQLSTATE de la escritura, en un punto de guardado propio; `null` si entra. */
function califSqlState(array $s, Closure $write): ?string
{
    try {
        Calif::as($s, fn () => DB::transaction($write));
    } catch (QueryException $e) {
        return $e->getCode();
    }

    return null;
}

test('datos.md §1.1 RN-CALIF-10 RN-CALIF-11: CHECK de tipo, de período lectivo y únicos de final y extraordinaria', function (): void {
    $s = Calif::world('calif-schema-period');
    $make = fn (array $overrides): Closure => fn () => Calif::period($s, $overrides);

    expect(califSqlState($s, $make(['kind' => 'anual'])))->toBe('23514')
        ->and(califSqlState($s, $make(['kind' => 'parcial'])))->toBe('23514')
        ->and(califSqlState($s, $make(['kind' => 'extraordinaria', 'position' => 0])))->toBe('23514')
        ->and(califSqlState($s, $make(['kind' => 'final'])))->toBe('23505')
        ->and(califSqlState($s, $make(['kind' => 'extraordinaria'])))->toBeNull();
});

test('datos.md §1.2 RN-CALIF-15: una asignación viva por (etapa, asignatura), con el nulo como valor', function (): void {
    $s = Calif::world('calif-schema-scale');
    $make = fn (?int $subject): Closure => fn () => GradingScaleAssignment::create([
        'academic_year_id' => $s['year']->id, 'education_level_id' => $s['ids']['level'], 'subject_id' => $subject, 'grading_scale_id' => $s['ids']['scale'],
    ]);

    expect(califSqlState($s, $make(null)))->toBe('23505')
        ->and(califSqlState($s, $make($s['ids']['mat'])))->toBeNull()
        ->and(califSqlState($s, $make($s['ids']['mat'])))->toBe('23505');
});

test('datos.md §1.3 RN-CALIF-20: estado, cierre y publicación coherentes; una evaluación viva por (período, grupo)', function (): void {
    $s = Calif::world('calif-schema-eval');
    $update = fn (array $values): Closure => fn () => DB::table('group_evaluations')->where('id', $s['evaluations']['A']->id)->update($values);
    $admin = $s['admin']->id;

    expect(califSqlState($s, $update(['status' => 'publicada'])))->toBe('23514')
        ->and(califSqlState($s, $update(['status' => 'cerrada'])))->toBe('23514')
        ->and(califSqlState($s, $update(['closed_at' => now(), 'closed_by' => $admin])))->toBe('23514')
        ->and(califSqlState($s, $update(['published_at' => now()])))->toBe('23514')
        ->and(califSqlState($s, $update(['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $admin])))->toBeNull()
        ->and(califSqlState($s, fn () => GroupEvaluation::create(['academic_year_id' => $s['year']->id, 'evaluation_period_id' => $s['period']->id, 'group_id' => $s['ids']['groupA']])))->toBe('23505');
});

test('datos.md §1.4 RN-CALIF-30: valor único o comentario, y una nota viva por (evaluación, matrícula, asignatura)', function (): void {
    $s = Calif::world('calif-schema-grade');
    [$e0, $e1] = $s['enrollments'];
    Calif::grade($s, 'A', $e0, 'mat');
    $make = fn (array $overrides): Closure => fn () => Grade::create(Calif::gradeBody($s, 'A', $e1, 'mat', $overrides));

    expect(califSqlState($s, fn () => Grade::create(Calif::gradeBody($s, 'A', $e0, 'mat'))))->toBe('23505')
        ->and(califSqlState($s, $make(['numeric_value' => null])))->toBe('23514')
        // Valor numérico y valor de escala a la vez: el CHECK va antes que la FK.
        ->and(califSqlState($s, $make(['scale_value_id' => 1])))->toBe('23514')
        ->and(califSqlState($s, $make(['numeric_value' => null, 'comment' => 'Solo comentario de prueba'])))->toBeNull();
});

test('CA-CALIF-007 CA-CALIF-023 INV-001: las FK compuestas impiden un padre de otro curso académico o de otro centro', function (): void {
    $s = Calif::world('calif-schema-fk');
    $planning = En::planningYear($s);
    $other = Calif::world('calif-schema-fk-b');
    [$e0] = $s['enrollments'];

    expect(califSqlState($s, fn () => GradingScaleAssignment::create([
        'academic_year_id' => $planning['year']->id, 'education_level_id' => Api::row($s['tenant'], 'education_levels', $planning['api']['level'])->id, 'subject_id' => null, 'grading_scale_id' => $s['ids']['scale'],
    ])))->toBe('23503')
        ->and(califSqlState($s, fn () => Grade::create(Calif::gradeBody($s, 'A', $e0, 'mat', ['subject_id' => $other['ids']['mat']]))))->toBe('23503')
        ->and(califSqlState($s, fn () => Grade::create(Calif::gradeBody($s, 'A', $other['enrollments'][0], 'mat'))))->toBe('23503')
        ->and(califSqlState($s, fn () => Grade::create(Calif::gradeBody($s, 'A', $e0, 'mat', ['grading_scale_id' => $other['ids']['scale']]))))->toBe('23503');
});

test('CA-CALIF-022 RN-CALIF-01 ADR-057: en un curso cerrado el motor rechaza altas, cambios y borrados de las cuatro tablas', function (): void {
    $s = Calif::world('calif-schema-closed');
    Calif::grades($s);
    Calif::component($s, 'A', 'mat', $s['enrollments'][0]);
    En::closeYear($s, $s['year']);

    foreach (['evaluation_periods', 'grading_scale_assignments', 'group_evaluations', 'grades', 'grading_components', 'component_grades'] as $table) {
        expect(califSqlState($s, fn () => DB::table($table)->update(['updated_at' => now()])))->toBe('YC001', $table)
            ->and(califSqlState($s, fn () => DB::table($table)->delete()))->toBe('YC001', $table);
    }

    // Solo anexar: el alta la frena el disparador del curso; el cambio y el borrado, la falta de privilegio.
    expect(califSqlState($s, fn () => GroupEvaluationTransition::create(Calif::transitionBody($s, 'publicacion'))))->toBe('YC001');
});

test('datos.md §1.7 RN-CALIF-25 ADR-034 §3: transiciones coherentes por tipo y de solo anexar', function (): void {
    $s = Calif::world('calif-schema-transition');
    $make = fn (string $kind, array $overrides = []): Closure => fn () => GroupEvaluationTransition::create(Calif::transitionBody($s, $kind, $overrides));

    expect(califSqlState($s, $make('anulacion')))->toBe('23514')
        ->and(califSqlState($s, $make('cierre')))->toBe('23514')
        ->and(califSqlState($s, $make('cierre', ['missing_grades' => -1])))->toBe('23514')
        ->and(califSqlState($s, $make('publicacion', ['missing_grades' => 0])))->toBe('23514')
        ->and(califSqlState($s, $make('reapertura')))->toBe('23514')
        ->and(califSqlState($s, $make('publicacion', ['reason' => 'Motivo de prueba'])))->toBe('23514')
        ->and(califSqlState($s, $make('reapertura', ['reason' => str_repeat('a', 501)])))->toBe('23514')
        ->and(califSqlState($s, $make('cierre', ['missing_grades' => 0])))->toBeNull()
        ->and(califSqlState($s, $make('reapertura', ['reason' => 'Motivo reservado de prueba'])))->toBeNull()
        ->and(califSqlState($s, fn () => DB::table('group_evaluation_transitions')->update(['missing_grades' => 1])))->toBe('42501')
        ->and(califSqlState($s, fn () => DB::table('group_evaluation_transitions')->delete()))->toBe('42501')
        ->and(json_encode(Alum::audit($s['tenant'], 'group_evaluation_transition', 'created')))->toContain('reapertura')->not->toContain('Motivo reservado');
});

test('datos.md §1.5 §1.6 RN-CALIF-40: peso, nombre y posición en rango; una nota de elemento viva por matrícula', function (): void {
    $s = Calif::world('calif-schema-component');
    $component = Calif::component($s, 'A', 'mat', $s['enrollments'][0]);
    $update = fn (array $values): Closure => fn () => DB::table('grading_components')->where('id', $component->id)->update($values);

    expect(califSqlState($s, $update(['weight' => 0])))->toBe('23514')
        ->and(califSqlState($s, $update(['weight' => 101])))->toBe('23514')
        ->and(califSqlState($s, $update(['name' => ''])))->toBe('23514')
        ->and(califSqlState($s, $update(['position' => 0])))->toBe('23514')
        ->and(califSqlState($s, fn () => ComponentGrade::create([
            'academic_year_id' => $s['year']->id, 'grading_component_id' => $component->id, 'enrollment_id' => $s['enrollments'][0], 'numeric_value' => '5.00',
        ])))->toBe('23505');
});

test('RN-CALIF-07 CA-CALIF-011 INV-003: la auditoría de una calificación registra el valor y no el comentario', function (): void {
    $s = Calif::world('calif-schema-audit');
    $grade = Calif::grade($s, 'A', $s['enrollments'][0], 'mat', ['comment' => 'Texto libre de prueba']);
    Calif::as($s, fn () => $grade->fill(['numeric_value' => '8.00', 'comment' => 'Otro texto de prueba'])->save());

    $created = Alum::audit($s['tenant'], 'grade', 'created');
    $updated = Alum::audit($s['tenant'], 'grade', 'updated');
    $all = json_encode([$created, $updated]);

    expect($created)->toHaveCount(1)
        ->and($updated)->toHaveCount(1)
        ->and($all)->toContain('8.00')->not->toContain('Texto libre de prueba')->not->toContain('Otro texto de prueba')
        ->and(Alum::audit($s['tenant'], 'group_evaluation', 'created'))->toHaveCount(2)
        ->and(Alum::audit($s['tenant'], 'evaluation_period', 'created'))->toHaveCount(1)
        ->and(Alum::audit($s['tenant'], 'grading_scale_assignment', 'created'))->toHaveCount(1)
        ->and(Calif::as($s, fn (): ?string => Grade::query()->findOrFail($grade->id)->numeric_value))->toBe('8.00');
});

test('datos.md §1.3 §1.4: publicación con fecha y autor a la vez, comentario de 1 a 2000 y valor de escala de la misma escala', function (): void {
    $s = Calif::world('calif-schema-db');
    [$e0, $e1] = $s['enrollments'];
    $admin = $s['admin']->id;
    $make = fn (array $overrides): Closure => fn () => Grade::create(Calif::gradeBody($s, 'A', $e1, 'mat', $overrides));
    $update = fn (array $values): Closure => fn () => DB::table('group_evaluations')->where('id', $s['evaluations']['A']->id)->update($values);
    $closed = ['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $admin];

    expect(califSqlState($s, $update($closed + ['published_at' => now()])))->toBe('23514')
        ->and(califSqlState($s, $update($closed + ['published_by' => $admin])))->toBe('23514')
        ->and(califSqlState($s, $update($closed + ['published_at' => now(), 'published_by' => $admin])))->toBeNull()
        ->and(califSqlState($s, $make(['comment' => ''])))->toBe('23514')
        ->and(califSqlState($s, $make(['comment' => str_repeat('a', 2001)])))->toBe('23514');

    $qualitative = Scales::create($s['tenant'], $s['admin'], Scales::qualitative($s['year']->public_id));
    $valueId = (int) Calif::as($s, fn () => DB::table('grading_scale_values')->whereNull('deleted_at')->min('id'));

    // El valor es de la escala cualitativa; la nota dice ser de la numérica.
    expect($qualitative['public_id'])->not->toBeEmpty()
        ->and(califSqlState($s, $make(['numeric_value' => null, 'scale_value_id' => $valueId])))->toBe('23503')
        ->and(califSqlState($s, $make(['numeric_value' => null, 'scale_value_id' => $valueId, 'grading_scale_id' => Api::row($s['tenant'], 'grading_scales', $qualitative['public_id'])->id])))->toBeNull();
});
