<?php

use App\Models\User;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\AdaptationPlanDay;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-004 (1.18-d, tramo 1), funcional.md §13.5, datos.md §1.9, permisos.md §3.1: tablas, vetos y resolutores del plan
// de adaptación. CA-INF-134, RN-INF-60, -61, INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con los grupos A (con tramo) y B, y un alumno matriculado en A. */
function infPlanWorld(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    $s['bandA'] = Inf::band($s, $s['groupA']);
    $s['enrollment'] = Inf::enroll($s, $s['groupA'], 'Uno');

    return $s;
}

function infPlanIn(array $s, Closure $fn): mixed
{
    return app(TenantContext::class)->runFor($s['tenant']->id, $fn);
}

/** Plan escrito por el modelo. */
function infPlan(array $s, string $enrollment, ?string $group = null, array $overrides = []): AdaptationPlan
{
    return infPlanIn($s, function () use ($enrollment, $group, $overrides): AdaptationPlan {
        $row = DB::table('enrollments')->where('public_id', $enrollment)->first();
        $groupId = $group === null ? $row->group_id : DB::table('groups')->where('public_id', $group)->value('id');

        return AdaptationPlan::create($overrides + [
            'academic_year_id' => $row->academic_year_id,
            'enrollment_id' => $row->id,
            'group_id' => $groupId,
            'student_person_id' => DB::table('students')->where('id', $row->student_id)->value('person_id'),
            'status' => AdaptationPlan::STATUS_DRAFT,
        ]);
    });
}

function infPlanDay(array $s, AdaptationPlan $plan, array $attributes = []): AdaptationPlanDay
{
    return infPlanIn($s, fn (): AdaptationPlanDay => AdaptationPlanDay::create($attributes + [
        'academic_year_id' => $plan->academic_year_id, 'plan_id' => $plan->id,
        'plan_date' => '2026-10-05', 'planned_entry' => '09:00', 'planned_exit' => '11:00',
    ]));
}

/** `true` si el motor rechaza la escritura. */
function infPlanRejected(array $s, Closure $fn): bool
{
    try {
        infPlanIn($s, fn () => DB::transaction($fn));
    } catch (QueryException) {
        return true;
    }

    return false;
}

/** @return list<string> */
function infPlanVisible(array $s, User $user, string $model): array
{
    return infPlanIn($s, fn (): array => app(ScopedQuery::class)
        ->constrain($model::query(), 'adaptacion_infantil', app(PermissionResolver::class)->decide($user, 'adaptacion_infantil.leer'), $user)
        ->orderBy('id')->pluck('public_id')->all());
}

test('CA-INF-134: una matrícula con plan no se anula (409 infant_adaptation_plans); eliminado el plan, sí', function (): void {
    $s = infPlanWorld('inf-plan-annul');
    $plan = infPlan($s, $s['enrollment']);

    $response = Inf::send($s, 'DELETE', "/enrollments/{$s['enrollment']}")->assertStatus(409);
    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_adaptation_plans']);

    infPlanIn($s, fn () => $plan->delete());
    Inf::send($s, 'DELETE', "/enrollments/{$s['enrollment']}")->assertNoContent();
});

test('CA-INF-134 RN-INF-12: con planes y sin partes no se cambia ni se quita el tramo (409); eliminados, sí', function (): void {
    $s = infPlanWorld('inf-plan-band');
    $plan = infPlan($s, $s['enrollment']);

    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '2-3'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.age_band_in_use');
    Inf::send($s, 'DELETE', "/infant-groups/{$s['bandA']}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.age_band_in_use');

    infPlanIn($s, fn () => $plan->delete());
    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '2-3'])->assertOk();
    Inf::send($s, 'DELETE', "/infant-groups/{$s['bandA']}")->assertNoContent();
});

test('CA-INF-134: el veto de borrado de grupo por planes actúa por sí solo, sin tramo ni matrículas; eliminados, no veta', function (): void {
    $s = infPlanWorld('inf-plan-group');
    $plan = infPlan($s, $s['enrollment'], $s['groupB']);

    $response = Inf::send($s, 'DELETE', "/groups/{$s['groupB']}")->assertStatus(409);
    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_adaptation_plans']);

    infPlanIn($s, fn () => $plan->delete());
    Inf::send($s, 'DELETE', "/groups/{$s['groupB']}")->assertNoContent();
});

test('REQ-INF-004 RN-INF-60: la base exige salida posterior a la entrada, coherencia de publicación y evolución, y un plan y un día vivos', function (): void {
    $s = infPlanWorld('inf-plan-checks');
    $plan = infPlan($s, $s['enrollment']);
    $day = infPlanDay($s, $plan);
    $newDay = fn (array $a): bool => infPlanRejected($s, fn () => AdaptationPlanDay::create($a + [
        'academic_year_id' => $plan->academic_year_id, 'plan_id' => $plan->id, 'plan_date' => '2026-10-06', 'planned_entry' => '09:00', 'planned_exit' => '11:00',
    ]));

    expect($newDay(['planned_exit' => '09:00']))->toBeTrue()
        ->and($newDay(['plan_date' => '2026-10-05']))->toBeTrue()
        ->and($newDay(['evolution' => 'Texto ficticio']))->toBeTrue()
        ->and($newDay(['evolution' => str_repeat('a', 2001), 'evolution_recorded_at' => now(), 'evolution_recorded_by' => $s['admin']->id]))->toBeTrue()
        ->and(infPlanRejected($s, fn () => $plan->fill(['status' => 'publicado'])->save()))->toBeTrue()
        ->and(infPlanRejected($s, fn () => infPlan($s, $s['enrollment'])))->toBeTrue();

    infPlanIn($s, fn () => $day->delete());
    expect($newDay(['plan_date' => '2026-10-05']))->toBeFalse();
});

test('REQ-INF-004 INV-002 RN-INF-61: el resolutor de grupo alcanza los planes y días de sus grupos; el de familia, solo lo publicado', function (): void {
    $s = infPlanWorld('inf-plan-scope');
    $mine = infPlan($s, $s['enrollment']);
    $other = infPlan($s, Inf::enroll($s, $s['groupA'], 'Dos'), $s['groupB']);
    $mineDay = infPlanDay($s, $mine);
    infPlanDay($s, $other);
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'educadora', ['adaptacion_infantil.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupA']}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();
    $stranger = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'sin_grupo', ['adaptacion_infantil.leer' => 'grupo']);

    expect(infPlanVisible($s, $teacher, AdaptationPlan::class))->toBe([$mine->public_id])
        ->and(infPlanVisible($s, $teacher, AdaptationPlanDay::class))->toBe([$mineDay->public_id])
        ->and(infPlanVisible($s, $stranger, AdaptationPlan::class))->toBe([])
        ->and(infPlanVisible($s, $stranger, AdaptationPlanDay::class))->toBe([]);
});

test('REQ-INF-004 INV-001 INV-003: el plan de un centro no existe en otro y su auditoría no lleva notas, evolución ni persona', function (): void {
    $s = infPlanWorld('inf-plan-audit');
    $plan = infPlan($s, $s['enrollment'], null, ['notes' => 'Nota ficticia reservada']);
    infPlanDay($s, $plan, ['evolution' => 'Evolución ficticia reservada', 'evolution_recorded_at' => now(), 'evolution_recorded_by' => $s['admin']->id]);

    foreach (['infant_adaptation_plan', 'infant_adaptation_plan_day'] as $type) {
        $rows = Alum::audit($s['tenant'], $type, 'created');
        expect($rows)->not->toBeEmpty()
            ->and(json_encode($rows))->not->toContain('reservada');
    }

    $b = infPlanWorld('inf-plan-audit-b');
    expect(infPlanIn($b, fn (): int => DB::table('infant_adaptation_plans')->count()))->toBe(0)
        ->and(infPlanIn($b, fn (): int => DB::table('infant_adaptation_plan_days')->count()))->toBe(0);
});
