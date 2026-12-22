<?php

use App\Modules\Acad\Domain\AcademicPeriodVeto;
use App\Modules\Acad\Domain\AcademicPeriodVetoContext;
use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;
use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;
use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\SubjectStructureDeletionVeto;
use App\Modules\Acad\Domain\VetoFailure;
use App\Modules\Acad\Domain\VetoOperation;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadPeriodHelpers as Periods;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;

// REQ-CALIF-001 (1.16-a T1), RN-ACAD-63 y RN-ACAD-77 (registros de vetos de períodos y escalas), RN-CALIF-14, RN-CALIF-17,
// RN-CALIF-29 (veto de asignatura), CA-CALIF-004, CA-CALIF-006, CA-CALIF-020, RN-CURSO-60, INV-001, INV-004, INV-015.
// Los vetos son dobles de test (los de `calif` llegan con sus tablas).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Veto de período con la semántica de `RN-CALIF-14`: borrado y cambio de tipo; las fechas se admiten. */
function periodVetoDouble(int $periodId): object
{
    return new class($periodId) implements AcademicPeriodVeto
    {
        /** @var list<AcademicPeriodVetoContext> */
        public array $calls = [];

        public function __construct(private int $periodId) {}

        public function moduleCode(): string
        {
            return 'calif';
        }

        public function check(AcademicPeriodVetoContext $context): ?VetoFailure
        {
            $this->calls[] = $context;
            $blocks = $context->periodId === $this->periodId && ($context->operation === VetoOperation::Deletion || $context->typeChanged);

            return $blocks ? new VetoFailure('enrollments', 1) : null;
        }
    };
}

/** Veto de escala que bloquea todo lo que `acad` le consulta (`RN-CALIF-17`). */
function scaleVetoDouble(): object
{
    return new class implements GradingScaleVeto
    {
        /** @var list<GradingScaleVetoContext> */
        public array $calls = [];

        public function moduleCode(): string
        {
            return 'calif';
        }

        public function check(GradingScaleVetoContext $context): ?VetoFailure
        {
            $this->calls[] = $context;

            return new VetoFailure('enrollments', 1);
        }
    };
}

/** Veto de asignatura que sabe en qué grupo hay referencias (`RN-CALIF-29`). */
function subjectVetoDouble(int $gradedSubject, int $gradedGroup): object
{
    return new class($gradedSubject, $gradedGroup) implements SubjectStructureDeletionVeto
    {
        public function __construct(private int $subject, private int $group) {}

        public function moduleCode(): string
        {
            return 'calif';
        }

        public function appliesTo(): StructureEntity
        {
            return StructureEntity::Subject;
        }

        public function check(int $internalId): ?VetoFailure
        {
            return $internalId === $this->subject ? new VetoFailure('enrollments', 1) : null;
        }

        public function checkGroupRemoval(int $subjectId, int $groupId): ?VetoFailure
        {
            return $subjectId === $this->subject && $groupId === $this->group ? new VetoFailure('enrollments', 1) : null;
        }
    };
}

test('RN-ACAD-63 RN-ACAD-77: los registros de vetos de períodos y escalas son singletons', function (): void {
    expect(app(AcademicPeriodVetoRegistry::class))->toBe(app(AcademicPeriodVetoRegistry::class))
        ->and(app(GradingScaleVetoRegistry::class))->toBe(app(GradingScaleVetoRegistry::class));
});

test('CA-CALIF-004 RN-CALIF-14 RN-ACAD-63: un período referenciado no se borra ni cambia de tipo (409 has_dependents); las fechas y el nombre sí cambian', function (): void {
    [$tenant, $admin, $year] = Periods::setup('veto-period');
    contractModule($tenant, 'calif');
    $level = Api::level($tenant, $admin, $year);
    $period = Periods::post($tenant, $admin, Periods::body($level))->assertCreated()->json('public_id');
    $veto = periodVetoDouble((int) Api::row($tenant, 'academic_periods', $period)->id);
    app(AcademicPeriodVetoRegistry::class)->register($veto);

    // Solo el nombre: `acad` no consulta.
    Periods::patch($tenant, $admin, $period, ['name_translations' => ['es-ES' => 'Otro nombre']])->assertOk();
    expect($veto->calls)->toBe([]);

    // Fechas: consulta y se admite.
    Periods::patch($tenant, $admin, $period, ['ends_on' => '2026-12-18'])->assertOk();
    expect($veto->calls)->toHaveCount(1)
        ->and([$veto->calls[0]->operation, $veto->calls[0]->typeChanged, $veto->calls[0]->datesChanged])->toBe([VetoOperation::Update, false, true]);

    $type = Periods::patch($tenant, $admin, $period, ['period_type' => 'cuatrimestre'])->assertStatus(409);

    expect($type->json('errors.dependents.0.code'))->toBe('acad.conflict.has_dependents')
        ->and($type->json('errors.dependents.0.params.dependents'))->toBe(['enrollments'])
        ->and($type->json('errors.dependents.0.message'))->toContain('No se puede cambiar «Otro nombre»')
        ->and(Api::row($tenant, 'academic_periods', $period)->period_type)->toBe('trimestre');

    $delete = Tt::send($tenant, $admin, 'DELETE', "/academic-periods/{$period}")->assertStatus(409);

    expect($delete->json('errors.dependents.0.params.dependents'))->toBe(['enrollments'])
        ->and($delete->json('errors.dependents.0.message'))->toContain('período lectivo')
        ->and(Api::row($tenant, 'academic_periods', $period)->deleted_at)->toBeNull();
});

test('CA-CALIF-004 RN-CURSO-60: con calif no contratado el veto de período no se ejecuta', function (): void {
    [$tenant, $admin, $year] = Periods::setup('veto-period-off');
    $level = Api::level($tenant, $admin, $year);
    $period = Periods::post($tenant, $admin, Periods::body($level))->assertCreated()->json('public_id');
    $veto = periodVetoDouble((int) Api::row($tenant, 'academic_periods', $period)->id);
    app(AcademicPeriodVetoRegistry::class)->register($veto);

    Periods::patch($tenant, $admin, $period, ['period_type' => 'cuatrimestre'])->assertOk();
    Tt::send($tenant, $admin, 'DELETE', "/academic-periods/{$period}")->assertNoContent();

    expect($veto->calls)->toBe([]);
});

test('CA-CALIF-006 RN-CALIF-17 RN-ACAD-77: en una numérica en uso no cambian rango, decimales ni umbral ni se borra; código y nombre sí', function (): void {
    [$tenant, $admin, $year] = Scales::setup('veto-numeric');
    contractModule($tenant, 'calif');
    $scale = Scales::create($tenant, $admin, Scales::numeric($year->public_id))['public_id'];
    $veto = scaleVetoDouble();
    app(GradingScaleVetoRegistry::class)->register($veto);

    Scales::patch($tenant, $admin, $scale, ['code' => 'NUM', 'name_translations' => ['es-ES' => 'Otra']])->assertOk();
    // Reenviar los mismos números no es un cambio.
    Scales::patch($tenant, $admin, $scale, ['min_value' => '0', 'max_value' => '10', 'decimals' => 2, 'passing_min_value' => '5'])->assertOk();
    expect($veto->calls)->toBe([]);

    foreach ([['min_value' => '1'], ['max_value' => '20'], ['decimals' => 1], ['passing_min_value' => '6']] as $body) {
        $response = Scales::patch($tenant, $admin, $scale, $body)->assertStatus(409);

        expect($response->json('errors.dependents.0.code'))->toBe('acad.conflict.has_dependents')
            ->and(end($veto->calls)->changedFields)->toBe(array_keys($body));
    }

    Scales::delete($tenant, $admin, $scale)->assertStatus(409);

    $row = Api::row($tenant, 'grading_scales', $scale);

    expect(end($veto->calls)->operation)->toBe(VetoOperation::Deletion)
        ->and([$row->deleted_at, $row->min_value, $row->max_value, $row->decimals, $row->passing_min_value])->toBe([null, '0.00', '10.00', 2, '5.00']);
});

test('CA-CALIF-006 RN-CALIF-17: en una cualitativa en uso no se borra un valor ni cambia su is_passing; etiquetas, orden y altas sí', function (): void {
    [$tenant, $admin, $year] = Scales::setup('veto-qualitative');
    contractModule($tenant, 'calif');
    $scale = Scales::create($tenant, $admin, Scales::qualitative($year->public_id));
    $veto = scaleVetoDouble();
    app(GradingScaleVetoRegistry::class)->register($veto);

    $values = array_map(fn (array $v): array => ['public_id' => $v['public_id'], 'code' => $v['code'], 'label_translations' => $v['label_translations'], 'is_passing' => $v['is_passing']], $scale['values']);
    $patch = fn (array $list) => Scales::patch($tenant, $admin, $scale['public_id'], ['values' => $list]);

    $relabelled = $values;
    $relabelled[0]['label_translations'] = ['es-ES' => 'No superado'];
    $patch(array_reverse($relabelled))->assertOk();
    $patch([...$values, Scales::value('MH', 'Matrícula de honor', true)])->assertOk();
    expect($veto->calls)->toBe([]);

    $current = Scales::get($tenant, $admin, "/grading-scales/{$scale['public_id']}")->assertOk()->json('values');
    $current = array_map(fn (array $v): array => ['public_id' => $v['public_id'], 'code' => $v['code'], 'label_translations' => $v['label_translations'], 'is_passing' => $v['is_passing']], $current);

    $repassed = $current;
    $repassed[0]['is_passing'] = true;
    $patch($repassed)->assertStatus(409);
    expect(end($veto->calls)->changedValueIds)->toHaveCount(1)->and(end($veto->calls)->removedValueIds)->toBe([]);

    $patch(array_slice($current, 1))->assertStatus(409);
    expect(end($veto->calls)->removedValueIds)->toHaveCount(1)->and(end($veto->calls)->changedValueIds)->toBe([])
        ->and(Scales::values($tenant))->toBe(6);
});

test('CA-CALIF-006 RN-CALIF-17: en una mixta en uso no cambian los límites de tramo; el nombre sí, aun reenviando los tramos', function (): void {
    [$tenant, $admin, $year] = Scales::setup('veto-mixed');
    contractModule($tenant, 'calif');
    $scale = Scales::create($tenant, $admin, Scales::mixed($year->public_id));
    $veto = scaleVetoDouble();
    app(GradingScaleVetoRegistry::class)->register($veto);

    $bands = array_map(fn (array $v): array => ['public_id' => $v['public_id'], 'code' => $v['code'], 'label_translations' => $v['label_translations'], 'range_min' => $v['range_min'], 'range_max' => $v['range_max']], $scale['values']);

    Scales::patch($tenant, $admin, $scale['public_id'], ['name_translations' => ['es-ES' => 'Otra'], 'values' => $bands])->assertOk();
    expect($veto->calls)->toBe([]);

    $bands[1]['range_max'] = '7.9';
    $bands[2]['range_min'] = '8';
    Scales::patch($tenant, $admin, $scale['public_id'], ['values' => $bands])->assertStatus(409);

    expect(end($veto->calls)->changedValueIds)->toHaveCount(2);
});

test('CA-CALIF-006 RN-CURSO-60: con calif no contratado el veto de escala no se ejecuta', function (): void {
    [$tenant, $admin, $year] = Scales::setup('veto-scale-off');
    $scale = Scales::create($tenant, $admin, Scales::numeric($year->public_id))['public_id'];
    $veto = scaleVetoDouble();
    app(GradingScaleVetoRegistry::class)->register($veto);

    Scales::patch($tenant, $admin, $scale, ['passing_min_value' => '6'])->assertOk();
    Scales::delete($tenant, $admin, $scale)->assertNoContent();

    expect($veto->calls)->toBe([]);
});

test('CA-CALIF-020 RN-CALIF-29: una asignatura vetada no se borra ni se quita del grupo con referencias (409, nada cambia); de otro grupo sí se quita', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-subject');
    contractModule($tenant, 'calif');
    $tree = Api::tree($tenant, $admin, $year);
    $groupB = Tt::send($tenant, $admin, 'POST', '/groups', ['course' => $tree['course'], 'code' => 'B', 'name' => 'Grupo B'])->assertCreated()->json('public_id');
    $subjectId = (int) Api::row($tenant, 'subjects', $tree['subject'])->id;
    $put = fn (string $group, array $subjects) => Tt::send($tenant, $admin, 'PUT', "/groups/{$group}/subjects", ['subjects' => $subjects]);
    $put($tree['group'], [$tree['subject']])->assertOk();
    $put($groupB, [$tree['subject']])->assertOk();
    app(StructureDeletionVetoRegistry::class)->register(subjectVetoDouble($subjectId, (int) Api::row($tenant, 'groups', $tree['group'])->id));

    $removal = $put($tree['group'], [])->assertStatus(409);

    expect($removal->json('errors.dependents.0.params.dependents'))->toBe(['enrollments'])
        ->and($put($tree['group'], [$tree['subject']])->assertOk()->json('data.0.public_id'))->toBe($tree['subject']);

    // El grupo B no tiene referencias: la retirada se admite.
    $put($groupB, [])->assertOk();

    // El borrado fusiona el veto con los dependientes propios de `acad`.
    expect(Tt::send($tenant, $admin, 'DELETE', "/subjects/{$tree['subject']}")->assertStatus(409)->json('errors.dependents.0.params.dependents'))
        ->toBe(['groups', 'enrollments'])
        ->and(Api::row($tenant, 'subjects', $tree['subject'])->deleted_at)->toBeNull();
});

test('RN-CALIF-29: un veto de asignatura que no distingue grupo se consulta también al retirarla; con el módulo no contratado, no', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-subject-plain');
    $tree = Api::tree($tenant, $admin, $year);
    $put = fn (array $subjects) => Tt::send($tenant, $admin, 'PUT', "/groups/{$tree['group']}/subjects", ['subjects' => $subjects]);
    $put([$tree['subject']])->assertOk();
    app(StructureDeletionVetoRegistry::class)->register(new class implements StructureDeletionVeto
    {
        public function moduleCode(): string
        {
            return 'calif';
        }

        public function appliesTo(): StructureEntity
        {
            return StructureEntity::Subject;
        }

        public function check(int $internalId): ?VetoFailure
        {
            return new VetoFailure('enrollments', 1);
        }
    });

    $put([])->assertOk();
    $put([$tree['subject']])->assertOk();
    // Sin usuario autenticado: `contractModule` escribe por la conexión de plataforma.
    resetSessionState();
    contractModule($tenant, 'calif');
    $put([])->assertStatus(409);
});
