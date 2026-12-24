<?php

use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Infrastructure\InfantRatioEnrollmentVeto;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a1), funcional.md §5.1 (`RN-INF-05`, `-06`), §9, §13.1.2, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Alta por la API de un alumno ficticio nuevo, sin comprobar el estado. */
function infTryEnroll(array $s, ?string $group, string $name, string $on = '2026-09-10')
{
    $student = AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01']);

    return Inf::send($s, 'POST', '/enrollments', array_filter([
        'student' => $student['public_id'], 'academic_year' => $s['year']->public_id, 'course' => $s['course'], 'group' => $group, 'enrolled_on' => $on,
    ], static fn ($value): bool => $value !== null));
}

/** @return array<string, mixed> */
function infFullGroup(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1);
    Inf::enroll($s, $s['groupA'], 'Primero');

    return $s;
}

function infEnrollmentsOf(array $s, string $group): int
{
    return count(Inf::send($s, 'GET', "/enrollments?academic_year={$s['year']->public_id}&group={$group}")->assertOk()->json('data'));
}

test('CA-INF-005: matricular en un grupo lleno es 409 inf.conflict.ratio_exceeded, sin nombres, y no crea la matrícula', function (): void {
    $s = infFullGroup('inf-ratio-full');

    $response = infTryEnroll($s, $s['groupA'], 'Segundo')->assertStatus(409)
        ->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded')
        ->assertJsonPath('errors.group.0.params', ['group' => $s['groupA'], 'group_name' => 'Grupo A', 'capacity' => 1, 'occupancy' => 1]);

    expect($response->getContent())->not->toContain('Primero')->not->toContain('Segundo')
        ->and(infEnrollmentsOf($s, $s['groupA']))->toBe(1);
});

test('CA-INF-006: tampoco se asigna ni se cambia a un grupo lleno', function (): void {
    $s = infFullGroup('inf-ratio-move');

    $loose = infTryEnroll($s, null, 'SinGrupo')->assertCreated()->json('public_id');
    Inf::send($s, 'PATCH', "/enrollments/{$loose}", ['group' => $s['groupA']])->assertStatus(409)
        ->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded');
    expect(Inf::send($s, 'GET', "/enrollments/{$loose}")->json('group'))->toBeNull();

    $other = infTryEnroll($s, $s['groupB'], 'EnB')->assertCreated()->json('public_id');
    $request = Inf::send($s, 'POST', '/group-change-requests', ['enrollment' => $other, 'to_group' => $s['groupA'], 'reason' => 'Motivo ficticio'])
        ->assertCreated()->json('public_id');
    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['matricula.aprobar', 'matricula.leer']);

    Inf::send($s, 'POST', "/group-change-requests/{$request}/approval", [], $approver)->assertStatus(409)
        ->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded');
    expect(Inf::send($s, 'GET', "/group-change-requests/{$request}")->json('status'))->toBe('pendiente')
        ->and(infEnrollmentsOf($s, $s['groupA']))->toBe(1)
        ->and(infEnrollmentsOf($s, $s['groupB']))->toBe(1);

    // Con una plaza más, la aprobación pasa (`RN-INF-06`).
    $rule = Inf::send($s, 'GET', "/infant-ratio-rules?academic_year={$s['year']->public_id}")->json('data.0.public_id');
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$rule}", ['max_students_per_group' => 2])->assertOk();
    Inf::send($s, 'POST', "/group-change-requests/{$request}/approval", [], $approver)->assertOk();
    expect(infEnrollmentsOf($s, $s['groupA']))->toBe(2);
});

test('CA-INF-011: sin tramo o sin regla se matricula y el estado es «sin control»', function (): void {
    $s = Inf::world('inf-ratio-free');
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1, '2-3');

    foreach (['groupA', 'groupB'] as $group) {
        infTryEnroll($s, $s[$group], "Uno{$group}")->assertCreated();
        infTryEnroll($s, $s[$group], "Dos{$group}")->assertCreated();
    }

    $rows = Inf::send($s, 'GET', "/infant-ratio-status?academic_year={$s['year']->public_id}")->assertOk()->json('data');

    expect(array_column($rows, 'state'))->toBe(['sin_control', 'sin_control'])
        ->and(array_column($rows, 'total_active_enrollments'))->toBe([2, 2]);
});

test('CA-INF-014 RMOD-009: con inf sin contratar no hay control de ratio y sus rutas son 403', function (): void {
    $s = infFullGroup('inf-ratio-off');
    DB::connection('pgsql_platform')->table('module_subscriptions')->where('tenant_id', $s['tenant']->id)->where('module_code', 'inf')->update(['enabled' => false]);
    Cache::forget('modules:inf:enabled');
    app()->forgetScopedInstances();
    Cache::flush();

    infTryEnroll($s, $s['groupA'], 'Segundo')->assertCreated();
    Inf::send($s, 'GET', "/infant-ratio-status?academic_year={$s['year']->public_id}")->assertForbidden()
        ->assertJsonPath('type', 'urn:pge:error:module-disabled');
});

test('CA-INF-016: una matrícula con fecha futura ya ocupa la plaza', function (): void {
    $s = Inf::world('inf-ratio-future');
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1);
    $future = $s['year']->ends_on->copy()->subDays(5)->toDateString();
    expect($future > now()->toDateString())->toBeTrue();

    infTryEnroll($s, $s['groupA'], 'Futuro', $future)->assertCreated();
    infTryEnroll($s, $s['groupA'], 'Hoy')->assertStatus(409)->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded');
});

test('CA-INF-018: una baja fechada a futuro ocupa la plaza hasta ese día', function (): void {
    $s = infFullGroup('inf-ratio-leaving');
    $first = Inf::send($s, 'GET', "/enrollments?academic_year={$s['year']->public_id}&group={$s['groupA']}")->assertOk()->json('data.0.public_id');
    $leaving = now()->addDays(30)->toDateString();

    Inf::send($s, 'POST', "/enrollments/{$first}/withdrawal", ['withdrawn_on' => $leaving, 'withdrawal_reason' => 'traslado'])->assertOk();

    infTryEnroll($s, $s['groupA'], 'Segundo')->assertStatus(409)->assertJsonPath('errors.group.0.code', 'inf.conflict.ratio_exceeded');
    expect(Inf::send($s, 'GET', "/infant-ratio-status?academic_year={$s['year']->public_id}")->assertOk()->json('data.0.total_active_enrollments'))->toBe(1);
});

test('CA-INF-018: una baja con fecha de hoy libera la plaza', function (): void {
    $s = infFullGroup('inf-ratio-left');
    $first = Inf::send($s, 'GET', "/enrollments?academic_year={$s['year']->public_id}&group={$s['groupA']}")->assertOk()->json('data.0.public_id');

    Inf::send($s, 'POST', "/enrollments/{$first}/withdrawal", ['withdrawn_on' => now()->toDateString(), 'withdrawal_reason' => 'traslado'])->assertOk();

    infTryEnroll($s, $s['groupA'], 'Segundo')->assertCreated();

});

test('REQ-INF-001: la referencia normativa admite 500 caracteres y no 501', function (): void {
    $s = Inf::world('inf-ratio-ref');
    $body = ['academic_year' => $s['year']->public_id, 'age_band' => '1-2', 'max_students_per_group' => 1];

    Inf::send($s, 'POST', '/infant-ratio-rules', $body + ['legal_reference' => str_repeat('ñ', 501)])->assertStatus(422)
        ->assertJsonPath('errors.legal_reference.0.code', 'inf.validation.text_too_long');
    Inf::send($s, 'POST', '/infant-ratio-rules', $body + ['legal_reference' => str_repeat('ñ', 500)])->assertCreated();
});

// #940: si el curso o el grupo no se encuentran (hoy inalcanzable, `alum` los bloquea antes) no se admite el alta sin control.
test('REQ-INF-001 (#940): el veto falla en cerrado si no encuentra el curso', function (): void {
    $s = infFullGroup('inf-ratio-closed');
    $years = Mockery::mock(AcademicYearDirectory::class, ['findById' => null]);
    app()->instance(AcademicYearDirectory::class, $years);

    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($s): void {
        $groupId = (int) DB::table('groups')->where('public_id', $s['groupA'])->value('id');
        $context = new EnrollmentVetoContext(EnrollmentVetoCase::Creation, null, 1, $s['year']->id, 1, null, $groupId);

        expect(fn () => (new InfantRatioEnrollmentVeto(EnrollmentVetoCase::Creation))->check($context))
            ->toThrow(LogicException::class);
    });
});
