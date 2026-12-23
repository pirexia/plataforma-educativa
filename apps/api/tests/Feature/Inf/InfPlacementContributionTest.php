<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentPlacement;
use App\Modules\Alum\Domain\EnrollmentPlacementContribution;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a2), funcional.md §13.2.2 puntos 1 a 3 (`OPEN-INF-31`, `-32`), CA-INF-100, INV-001, INV-007, INV-015:
// contribución de `alum` posterior a guardar la matrícula y lectura de las que ocupan plaza.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Contribución de prueba de `inf`: recuerda lo que ve y, si se le pide, ejecuta un fallo. */
final class ProbePlacementContribution implements EnrollmentPlacementContribution
{
    /** @var list<EnrollmentPlacement> */
    public array $seen = [];

    public function __construct(public ?Closure $then = null) {}

    public function moduleCode(): string
    {
        return 'inf';
    }

    public function afterPlacement(EnrollmentPlacement $placement): void
    {
        $this->seen[] = $placement;

        if ($this->then !== null) {
            ($this->then)($placement);
        }
    }
}

/** Anota dos veces el consumo de una concesión: un `23505` real, como el que daría una carrera entre consumos. */
function infDoubleConsumption(EnrollmentPlacement $p): void
{
    $base = ['academic_year_id' => $p->academicYearId, 'group_id' => $p->toGroupId];
    $grant = InfantRatioException::create($base + ['kind' => 'concesion', 'justification' => 'Justificación ficticia']);

    foreach ([1, 2] as $attempt) {
        InfantRatioException::create($base + ['kind' => 'consumo', 'grant_id' => $grant->id, 'enrollment_id' => $p->enrollmentId]);
    }
}

function infProbe(?Closure $then = null): ProbePlacementContribution
{
    $probe = new ProbePlacementContribution($then);
    app(EnrollmentPlacementContributionRegistry::class)->register($probe);

    return $probe;
}

function infRows(array $s, string $table): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table($table)->count());
}

function infGroupOf(array $s, string $enrollment): ?int
{
    $group = Api::row($s['tenant'], 'enrollments', $enrollment)->group_id;

    return $group === null ? null : (int) $group;
}

test('CA-INF-100 §13.2.2 punto 1: la contribución corre tras guardar en el alta con grupo, el primer grupo y el cambio de grupo; no en el alta sin grupo, la edición, la baja ni la anulación', function (): void {
    $s = Inf::world('inf-place');
    $probe = infProbe();
    $ids = fn (string $group): int => (int) Api::row($s['tenant'], 'groups', $group)->id;
    $body = fn (string $name): array => [
        'student' => AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01'])['public_id'],
        'academic_year' => $s['year']->public_id, 'course' => $s['course'], 'enrolled_on' => '2026-09-10',
    ];

    $loose = Inf::send($s, 'POST', '/enrollments', $body('SinGrupo'))->assertCreated()->json('public_id');
    Inf::send($s, 'PATCH', "/enrollments/{$loose}", ['enrolled_on' => '2026-09-11'])->assertOk();
    expect($probe->seen)->toBe([]);

    $placed = Inf::send($s, 'POST', '/enrollments', $body('EnA') + ['group' => $s['groupA']])->assertCreated()->json('public_id');
    Inf::send($s, 'PATCH', "/enrollments/{$loose}", ['group' => $s['groupA']])->assertOk();
    $request = Inf::send($s, 'POST', '/group-change-requests', ['enrollment' => $placed, 'to_group' => $s['groupB'], 'reason' => 'Motivo ficticio'])->assertCreated()->json('public_id');
    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['matricula.aprobar', 'matricula.leer']);
    Inf::send($s, 'POST', "/group-change-requests/{$request}/approval", [], $approver)->assertOk();
    Inf::send($s, 'PATCH', "/enrollments/{$placed}", ['enrolled_on' => '2026-09-12'])->assertOk();
    Inf::send($s, 'POST', "/enrollments/{$placed}/withdrawal", ['withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado'])->assertOk();
    Inf::send($s, 'DELETE', "/enrollments/{$loose}")->assertNoContent();

    expect(array_map(static fn (EnrollmentPlacement $p): array => [$p->enrollmentId, $p->fromGroupId, $p->toGroupId], $probe->seen))->toBe([
        [(int) Api::row($s['tenant'], 'enrollments', $placed)->id, null, $ids($s['groupA'])],
        [(int) Api::row($s['tenant'], 'enrollments', $loose)->id, null, $ids($s['groupA'])],
        [(int) Api::row($s['tenant'], 'enrollments', $placed)->id, $ids($s['groupA']), $ids($s['groupB'])],
    ])
        ->and($probe->seen[0]->academicYearId)->toBe((int) $s['year']->id)
        ->and($probe->seen[0]->studentId)->toBe((int) Api::row($s['tenant'], 'enrollments', $placed)->student_id)
        ->and($probe->seen[0]->courseId)->toBe((int) Api::row($s['tenant'], 'courses', $s['course'])->id);
});

test('CA-INF-100: si la contribución falla al matricular, al asignar o al cambiar de grupo, se revierte la operación entera', function (): void {
    $s = Inf::world('inf-place-fail');
    $body = fn (string $name): array => [
        'student' => AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01'])['public_id'],
        'academic_year' => $s['year']->public_id, 'course' => $s['course'], 'enrolled_on' => '2026-09-10',
    ];
    $loose = Inf::send($s, 'POST', '/enrollments', $body('SinGrupo'))->assertCreated()->json('public_id');
    $placed = Inf::send($s, 'POST', '/enrollments', $body('EnB') + ['group' => $s['groupB']])->assertCreated()->json('public_id');
    $request = Inf::send($s, 'POST', '/group-change-requests', ['enrollment' => $placed, 'to_group' => $s['groupA'], 'reason' => 'Motivo ficticio'])->assertCreated()->json('public_id');
    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['matricula.aprobar', 'matricula.leer']);
    $before = infRows($s, 'enrollments');

    $probe = infProbe(function (EnrollmentPlacement $p): void {
        InfantRatioException::create(['academic_year_id' => $p->academicYearId, 'group_id' => $p->toGroupId, 'kind' => 'concesion', 'justification' => 'Justificación ficticia']);

        throw new RuntimeException('fallo simulado al anotar el consumo');
    });

    Inf::send($s, 'POST', '/enrollments', $body('Nuevo') + ['group' => $s['groupA']])->assertStatus(500);
    Inf::send($s, 'PATCH', "/enrollments/{$loose}", ['group' => $s['groupA']])->assertStatus(500);
    Inf::send($s, 'POST', "/group-change-requests/{$request}/approval", [], $approver)->assertStatus(500);

    expect($probe->seen)->toHaveCount(3)
        ->and(infRows($s, 'enrollments'))->toBe($before)
        ->and(infRows($s, 'infant_ratio_exceptions'))->toBe(0)
        ->and(infGroupOf($s, $loose))->toBeNull()
        ->and(infGroupOf($s, $placed))->toBe((int) Api::row($s['tenant'], 'groups', $s['groupB'])->id)
        ->and(Inf::send($s, 'GET', "/group-change-requests/{$request}")->json('status'))->toBe('pendiente');
});

test('CA-INF-100 §13.2.2 punto 2: un 23505 de la contribución no sale como already_enrolled y no deja matrícula', function (): void {
    $s = En::scenario('inf-place-unique');
    resetSessionState();
    contractModule($s['tenant'], 'inf');
    infProbe(infDoubleConsumption(...));

    $thrown = null;

    try {
        En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0)));
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(QueryException::class)
        ->and($thrown->errorInfo[0])->toBe('23505')
        ->and(infRows($s, 'enrollments'))->toBe(0)
        ->and(infRows($s, 'infant_ratio_exceptions'))->toBe(0);
});

test('CA-INF-100 RN-CURSO-60: con inf sin contratar la contribución no se ejecuta', function (): void {
    $s = En::scenario('inf-place-off');
    $probe = infProbe(static fn () => throw new RuntimeException('no debe ejecutarse'));
    Cache::flush();

    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0)));

    expect($probe->seen)->toBe([])->and(infRows($s, 'enrollments'))->toBe(1);
});

test('§13.2.2 punto 3 OPEN-INF-32: occupyingEnrollmentsOfGroup da las activas y las bajas a futuro; con startedOnly, solo las iniciadas', function (): void {
    $s = En::scenario('inf-occupying');
    $make = fn (int $i, string $on) => En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, $i, ['enrolled_on' => $on])));
    $started = $make(0, '2026-09-10');
    $future = $make(1, '2027-03-01');
    $leaving = $make(2, '2026-09-10');
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $leaving->public_id, ['withdrawn_on' => '2026-12-20', 'withdrawal_reason' => 'traslado']));
    $group = (int) Api::row($s['tenant'], 'groups', $s['api']['group'])->id;
    $ids = fn (array $scenario, string $date, bool $startedOnly = false): array => array_column(
        En::as($scenario['tenant'], $scenario['admin'], fn () => app(EnrollmentRoster::class)->occupyingEnrollmentsOfGroup($group, CarbonImmutable::parse($date), $startedOnly)),
        'enrollmentId',
    );

    expect($ids($s, '2026-12-01'))->toBe([(int) $started->id, (int) $future->id, (int) $leaving->id])
        ->and($ids($s, '2026-12-01', true))->toBe([(int) $started->id, (int) $leaving->id])
        ->and($ids($s, '2026-12-20'))->toBe([(int) $started->id, (int) $future->id])
        ->and($ids($s, '2026-09-01', true))->toBe([]);

    // INV-001.
    $other = En::scenario('inf-occupying-b');
    expect($ids($other, '2026-12-01'))->toBe([]);
});
