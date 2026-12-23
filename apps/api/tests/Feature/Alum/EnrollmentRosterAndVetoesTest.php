<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AlumEnrollmentHelpers as En;

// REQ-ACAD-003 (1.13-a1), REQ-ALUM-002, asistencia.md §8.2 y §8.2.1, RN-ACAD-167, RN-ACAD-175, RN-ALUM-25, INV-001,
// INV-007, INV-015: `EnrollmentRoster` y el registro único de vetos de matrícula de `alum`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Veto de prueba: cumple siempre para el caso y el módulo dados y recuerda los contextos que ha visto. */
final class ProbeEnrollmentVeto implements EnrollmentVeto
{
    /** @var list<EnrollmentVetoContext> */
    public array $seen = [];

    public function __construct(private readonly EnrollmentVetoCase $case, private readonly string $module = 'acad') {}

    public function moduleCode(): string
    {
        return $this->module;
    }

    public function appliesTo(): EnrollmentVetoCase
    {
        return $this->case;
    }

    public function check(EnrollmentVetoContext $context): ?EnrollmentVetoFailure
    {
        $this->seen[] = $context;

        return new EnrollmentVetoFailure('attendance_marks', 3);
    }
}

function rosterThrown(Closure $fn): ApiException
{
    try {
        $fn();
    } catch (ApiException $e) {
        return $e;
    }

    throw new RuntimeException('Se esperaba una ApiException.');
}

/** Matrícula alta por el servicio. */
function rosterEnroll(array $s, int $student, array $overrides = []): Enrollment
{
    return En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, $student, $overrides)));
}

test('RN-ACAD-167 §8.2: activeEnrollmentsOfGroup devuelve las matrículas activas y vivas del grupo que cubren la fecha, con id, public_id y persona; baja, anulada, futura y otro grupo no cuentan', function (): void {
    $s = En::scenario('ros-main');
    $inA = rosterEnroll($s, 0, ['enrolled_on' => '2026-09-10']);
    $late = rosterEnroll($s, 1, ['enrolled_on' => '2026-12-01']);
    $other = rosterEnroll($s, 2, ['group' => $s['groupB']]);
    $groupA = (int) Api::row($s['tenant'], 'groups', $s['api']['group'])->id;
    $personOf = fn (int $i): int => (int) app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('students')->join('people', 'people.id', '=', 'students.person_id')->where('students.public_id', $s['students'][$i]['public_id'])->value('people.id'));

    $roster = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup($groupA, CarbonImmutable::parse('2026-11-02')));

    expect($roster)->toHaveCount(1)
        ->and($roster[0]->enrollmentId)->toBe((int) $inA->id)
        ->and($roster[0]->publicId)->toBe($inA->public_id)
        ->and($roster[0]->studentPersonId)->toBe($personOf(0));

    // Con la fecha posterior entra la matrícula tardía; dada de baja o anulada, sale.
    $later = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup($groupA, CarbonImmutable::parse('2026-12-01')));
    expect(array_column($later, 'enrollmentId'))->toBe([(int) $inA->id, (int) $late->id]);

    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $inA->public_id, ['withdrawn_on' => '2026-11-10', 'withdrawal_reason' => 'traslado']));
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $late->public_id));
    $after = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup($groupA, CarbonImmutable::parse('2026-12-01')));

    expect($after)->toBe([])
        ->and(En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup(999999999, CarbonImmutable::parse('2026-12-01'))))->toBe([])
        ->and($other->group_id)->not->toBeNull();
});

test('INV-001 RN-ACAD-167: EnrollmentRoster no devuelve matrículas de otro centro', function (): void {
    $a = En::scenario('ros-iso-a');
    rosterEnroll($a, 0);
    $groupA = (int) Api::row($a['tenant'], 'groups', $a['api']['group'])->id;
    $b = En::scenario('ros-iso-b');

    $fromB = En::as($b['tenant'], $b['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup($groupA, CarbonImmutable::parse('2026-11-02')));
    $fromA = En::as($a['tenant'], $a['admin'], fn () => app(EnrollmentRoster::class)->activeEnrollmentsOfGroup($groupA, CarbonImmutable::parse('2026-11-02')));

    expect($fromB)->toBe([])->and($fromA)->toHaveCount(1);
});

test('RN-ACAD-175 RN-ALUM-25 §8.2.1: un veto de anulación que se cumple da 409 has_dependents con params.dependents y la matrícula sigue; la baja no se veta', function (): void {
    $s = En::scenario('veto-annul');
    $e = rosterEnroll($s, 0);
    $probe = new ProbeEnrollmentVeto(EnrollmentVetoCase::Annulment);
    app(EnrollmentVetoRegistry::class)->register($probe);

    $thrown = En::as($s['tenant'], $s['admin'], fn () => rosterThrown(fn () => app(EnrollmentService::class)->annul($s['admin'], $e->public_id)));

    expect($thrown->status)->toBe(409)
        ->and($thrown->detailKey)->toBe('alum.conflict.has_dependents')
        ->and($thrown->errors['dependents'][0]['params']['dependents'])->toBe(['attendance_marks'])
        ->and($probe->seen)->toHaveCount(1)
        ->and($probe->seen[0]->case)->toBe(EnrollmentVetoCase::Annulment)
        ->and($probe->seen[0]->enrollmentId)->toBe((int) $e->id)
        ->and(En::liveCount($s['tenant']))->toBe(1);

    // La baja no es una anulación: no se veta y la matrícula queda en `baja`.
    $done = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $e->public_id, ['withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado']));
    expect($done->status)->toBe('baja')->and($probe->seen)->toHaveCount(1);
});

test('RN-ACAD-175 RN-CURSO-60: un veto de un módulo no contratado en el centro no se ejecuta; sin vetos, la anulación se permite', function (): void {
    $s = En::scenario('veto-module');
    $e = rosterEnroll($s, 0);
    $skipped = new ProbeEnrollmentVeto(EnrollmentVetoCase::Annulment, 'prl');
    app(EnrollmentVetoRegistry::class)->register($skipped);

    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $e->public_id));

    expect($skipped->seen)->toBe([])->and(En::liveCount($s['tenant']))->toBe(0);
});

test('§8.2.1: el registro es único para todos los casos; el alta y el cambio de grupo (incluida la primera asignación) los ejecutan con su contexto y un caso no ejecuta los de otro', function (): void {
    $s = En::scenario('veto-cases');
    $fresh = En::scenario('veto-cases-2');
    // Matrícula sin grupo, creada antes de registrar ningún veto (el registro es un singleton del contenedor).
    $enrollment = rosterEnroll($fresh, 0, ['group' => null]);
    $registry = app(EnrollmentVetoRegistry::class);
    $creation = new ProbeEnrollmentVeto(EnrollmentVetoCase::Creation);
    $change = new ProbeEnrollmentVeto(EnrollmentVetoCase::GroupChange);
    $registry->register($creation);
    $registry->register($change);

    $created = En::as($s['tenant'], $s['admin'], fn () => rosterThrown(fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0))));

    expect($created->status)->toBe(409)
        ->and($creation->seen)->toHaveCount(1)
        ->and($creation->seen[0]->enrollmentId)->toBeNull()
        ->and($creation->seen[0]->toGroupId)->not->toBeNull()
        ->and($change->seen)->toBe([])
        ->and(En::liveCount($s['tenant']))->toBe(0);

    // Primera asignación de grupo a la matrícula sin grupo: caso `GroupChange`, no `Creation`.
    $change2 = $change;

    $assign = En::as($fresh['tenant'], $fresh['admin'], fn () => rosterThrown(fn () => app(EnrollmentService::class)->update($fresh['admin'], $enrollment->public_id, ['group' => $fresh['api']['group']])));

    expect($assign->status)->toBe(409)
        ->and($change2->seen)->toHaveCount(1)
        ->and($change2->seen[0]->fromGroupId)->toBeNull()
        ->and($change2->seen[0]->toGroupId)->not->toBeNull()
        ->and(app(TenantContext::class)->runFor($fresh['tenant']->id, fn () => DB::table('enrollments')->where('public_id', $enrollment->public_id)->value('group_id')))->toBeNull();
});

test('RN-ACAD-167 §8.2 (ampliación 1.13-a2): entriesByIds y entriesByPublicIds resuelven matrículas vivas de cualquier estado, no las anuladas, no las de otro centro ni desconocidas', function (): void {
    $s = En::scenario('ros-keys');
    $a = rosterEnroll($s, 0);
    $b = rosterEnroll($s, 1);
    $c = rosterEnroll($s, 2, ['group' => $s['groupB']]);
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $a->public_id, ['withdrawn_on' => '2026-11-10', 'withdrawal_reason' => 'traslado']));
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $b->public_id));
    $roster = fn () => app(EnrollmentRoster::class);

    $byId = En::as($s['tenant'], $s['admin'], fn () => $roster()->entriesByIds([(int) $a->id, (int) $b->id, (int) $c->id, 999999999]));
    $byPublic = En::as($s['tenant'], $s['admin'], fn () => $roster()->entriesByPublicIds([$a->public_id, $b->public_id, $c->public_id, '01ARZ3NDEKTSV4RRFFQ69G5FAV']));

    expect(array_keys($byId))->toBe([(int) $a->id, (int) $c->id])
        ->and($byId[(int) $a->id]->publicId)->toBe($a->public_id)
        ->and(array_keys($byPublic))->toBe([$a->public_id, $c->public_id])
        ->and($byPublic[$c->public_id]->enrollmentId)->toBe((int) $c->id)
        ->and(En::as($s['tenant'], $s['admin'], fn () => $roster()->entriesByIds([])))->toBe([])
        ->and(En::as($s['tenant'], $s['admin'], fn () => $roster()->entriesByPublicIds([])))->toBe([]);

    // INV-001: otro centro no resuelve nada del primero.
    $other = En::scenario('ros-keys-b');
    expect(En::as($other['tenant'], $other['admin'], fn () => $roster()->entriesByIds([(int) $a->id, (int) $c->id])))->toBe([])
        ->and(En::as($other['tenant'], $other['admin'], fn () => $roster()->entriesByPublicIds([$a->public_id])))->toBe([]);
});

test('REQ-INF-001 CA-INF-005 OPEN-INF-27: un veto con error propio da 409 con su código y sus parámetros en errors.group, gana a los dependientes simples y no crea la matrícula', function (): void {
    $s = En::scenario('veto-own-error');
    $registry = app(EnrollmentVetoRegistry::class);
    $registry->register(new ProbeEnrollmentVeto(EnrollmentVetoCase::Creation));
    $registry->register(new class implements EnrollmentVeto
    {
        public function moduleCode(): string
        {
            return 'acad';
        }

        public function appliesTo(): EnrollmentVetoCase
        {
            return EnrollmentVetoCase::Creation;
        }

        public function check(EnrollmentVetoContext $context): ?EnrollmentVetoFailure
        {
            return new EnrollmentVetoFailure('infant_ratio', 1, 'inf.conflict.ratio_exceeded', ['group' => 'A', 'capacity' => 8, 'occupancy' => 8]);
        }
    });

    $thrown = En::as($s['tenant'], $s['admin'], fn () => rosterThrown(fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0))));

    expect($thrown->status)->toBe(409)
        ->and($thrown->detailKey)->toBe('inf.conflict.ratio_exceeded')
        ->and($thrown->detailParams)->toBe(['group' => 'A', 'capacity' => 8, 'occupancy' => 8])
        ->and(array_keys($thrown->errors))->toBe(['group'])
        ->and($thrown->errors['group'][0]['code'])->toBe('inf.conflict.ratio_exceeded')
        ->and($thrown->errors['group'][0]['params'])->toBe(['group' => 'A', 'capacity' => 8, 'occupancy' => 8])
        ->and(app(TenantContext::class)->runFor($s['tenant']->id, fn () => Enrollment::query()->count()))->toBe(0);
});
