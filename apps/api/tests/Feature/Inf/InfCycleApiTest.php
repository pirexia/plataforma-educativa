<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a1), api.md §1.1 a §1.4, funcional.md §5.1 (RN-INF-01 a -05, -08), CA-INF-002 a -004, OPEN-INF-29,
// INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-INF-002 RN-INF-01 RN-INF-02: marcar una etapa infantil privada responde 201, se audita y se lee; primaria o concertada son 422', function (): void {
    $s = Inf::world('inf-mark');

    $created = Inf::send($s, 'POST', '/infant-cycle-levels', ['academic_year' => $s['year']->public_id, 'education_level' => $s['levels']['INF'], 'age_cutoff_date' => '2026-12-31'])
        ->assertCreated()
        ->assertJsonPath('education_level.public_id', $s['levels']['INF'])
        ->assertJsonPath('education_level.name', 'Etapa INF')
        ->assertJsonPath('academic_year.public_id', $s['year']->public_id)
        ->assertJsonPath('age_cutoff_date', '2026-12-31')
        ->assertJsonPath('development_scale', null);
    $id = $created->json('public_id');

    expect(Scales::audit($s['tenant'], 'infant_cycle_level', 'created'))->toHaveCount(1);

    foreach (['PRI', 'INFC'] as $level) {
        $response = Inf::send($s, 'POST', '/infant-cycle-levels', ['academic_year' => $s['year']->public_id, 'education_level' => $s['levels'][$level], 'age_cutoff_date' => '2026-12-31'])->assertStatus(422);
        expect(Scales::errorCode($response, 'education_level'))->toBe('inf.validation.level_not_first_cycle');
    }

    $cases = [
        [['age_cutoff_date' => '2026-12-31'], 'education_level', 'inf.validation.level_already_marked'],
        [['education_level' => $s['levels']['INF2'], 'age_cutoff_date' => '2025-12-31'], 'age_cutoff_date', 'inf.validation.cutoff_outside_academic_year'],
        [['education_level' => $s['levels']['INF2'], 'age_cutoff_date' => '2026-02-30'], 'age_cutoff_date', 'inf.validation.cutoff_required'],
        [['education_level' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'education_level', 'inf.validation.education_level_not_found'],
        [['academic_year' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'], 'academic_year', 'inf.validation.academic_year_not_found'],
    ];

    foreach ($cases as [$overrides, $field, $code]) {
        $response = Inf::send($s, 'POST', '/infant-cycle-levels', $overrides + ['academic_year' => $s['year']->public_id, 'education_level' => $s['levels']['INF'], 'age_cutoff_date' => '2026-12-31'])->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe($code);
    }

    Inf::send($s, 'GET', "/infant-cycle-levels?academic_year={$s['year']->public_id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $id);
    Inf::send($s, 'GET', '/infant-cycle-levels')->assertStatus(422);
    Inf::send($s, 'GET', "/infant-cycle-levels/{$id}")->assertOk();
    Inf::send($s, 'PATCH', "/infant-cycle-levels/{$id}", ['age_cutoff_date' => '2027-01-31'])->assertOk()->assertJsonPath('age_cutoff_date', '2027-01-31');
    Inf::send($s, 'PATCH', "/infant-cycle-levels/{$id}", ['age_cutoff_date' => '2028-01-31'])->assertStatus(422);
    Inf::send($s, 'PATCH', '/infant-cycle-levels/01ZZZZZZZZZZZZZZZZZZZZZZZZ', ['age_cutoff_date' => 'x'])->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-cycle-levels/{$id}")->assertNoContent();

    expect(Scales::audit($s['tenant'], 'infant_cycle_level', 'updated'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'infant_cycle_level', 'deleted'))->toHaveCount(1)
        ->and(Tt::count($s['tenant'], 'infant_cycle_levels', false))->toBe(1)
        ->and(Tt::count($s['tenant'], 'infant_cycle_levels'))->toBe(0);
});

test('CA-INF-003 RN-INF-03: el tramo solo se asigna a un grupo de una etapa marcada, uno por grupo, y la etapa con tramos no se desmarca', function (): void {
    $s = Inf::world('inf-band');

    $response = Inf::send($s, 'POST', '/infant-groups', ['group' => $s['groupA'], 'age_band' => '1-2'])->assertStatus(422);
    expect(Scales::errorCode($response, 'group'))->toBe('inf.validation.group_not_in_first_cycle');

    $level = Inf::mark($s);
    $response = Inf::send($s, 'POST', '/infant-groups', ['group' => $s['groupPri'], 'age_band' => '1-2'])->assertStatus(422);
    expect(Scales::errorCode($response, 'group'))->toBe('inf.validation.group_not_in_first_cycle');
    $response = Inf::send($s, 'POST', '/infant-groups', ['group' => $s['groupA'], 'age_band' => '3-4'])->assertStatus(422);
    expect(Scales::errorCode($response, 'age_band'))->toBe('inf.validation.age_band_invalid');

    $id = Inf::send($s, 'POST', '/infant-groups', ['group' => $s['groupA'], 'age_band' => '1-2'])->assertCreated()
        ->assertJsonPath('group.public_id', $s['groupA'])->assertJsonPath('group.code', 'A')->assertJsonPath('age_band', '1-2')->json('public_id');
    $response = Inf::send($s, 'POST', '/infant-groups', ['group' => $s['groupA'], 'age_band' => '0-1'])->assertStatus(422);
    expect(Scales::errorCode($response, 'group'))->toBe('inf.validation.group_already_banded');

    Inf::send($s, 'PATCH', "/infant-groups/{$id}", ['age_band' => '2-3'])->assertOk()->assertJsonPath('age_band', '2-3');
    Inf::send($s, 'GET', "/infant-groups?academic_year={$s['year']->public_id}&age_band=2-3")->assertOk()->assertJsonCount(1, 'data');
    Inf::send($s, 'GET', "/infant-groups?academic_year={$s['year']->public_id}&age_band=0-1")->assertOk()->assertJsonCount(0, 'data');

    Inf::send($s, 'DELETE', "/infant-cycle-levels/{$level}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.level_has_groups');
    Inf::send($s, 'DELETE', "/infant-groups/{$id}")->assertNoContent();
    Inf::send($s, 'DELETE', "/infant-cycle-levels/{$level}")->assertNoContent();

    expect(Scales::audit($s['tenant'], 'infant_group', 'created'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'infant_group', 'deleted'))->toHaveCount(1);
});

test('CA-INF-004 RN-INF-04: una regla sin referencia normativa o con máximo 0 es 422; una por tramo y curso', function (): void {
    $s = Inf::world('inf-rule');
    $body = ['academic_year' => $s['year']->public_id, 'age_band' => '1-2', 'max_students_per_group' => 8, 'legal_reference' => 'Norma ficticia 1/2026'];

    foreach ([
        [['legal_reference' => '   '], 'legal_reference', 'inf.validation.legal_reference_required'],
        [['legal_reference' => "Nor\x00ma"], 'legal_reference', 'inf.validation.text_invalid'],
        [['max_students_per_group' => 0], 'max_students_per_group', 'inf.validation.max_invalid'],
        [['max_students_per_group' => '8'], 'max_students_per_group', 'inf.validation.max_invalid'],
        [['max_students_per_group' => 3000000000], 'max_students_per_group', 'inf.validation.max_invalid'],
    ] as [$overrides, $field, $code]) {
        $response = Inf::send($s, 'POST', '/infant-ratio-rules', array_merge($body, $overrides))->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe($code);
    }

    $id = Inf::send($s, 'POST', '/infant-ratio-rules', $body)->assertCreated()->assertJsonPath('max_students_per_group', 8)->json('public_id');
    $response = Inf::send($s, 'POST', '/infant-ratio-rules', $body)->assertStatus(422);
    expect(Scales::errorCode($response, 'age_band'))->toBe('inf.validation.rule_already_exists');

    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$id}", ['max_students_per_group' => 0])->assertStatus(422);
    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$id}", ['max_students_per_group' => 6])->assertOk()
        ->assertJsonPath('max_students_per_group', 6)->assertJsonPath('legal_reference', 'Norma ficticia 1/2026');
    Inf::send($s, 'GET', "/infant-ratio-rules?academic_year={$s['year']->public_id}")->assertOk()->assertJsonCount(1, 'data');
    Inf::send($s, 'DELETE', "/infant-ratio-rules/{$id}")->assertNoContent();
    Inf::send($s, 'POST', '/infant-ratio-rules', $body)->assertCreated();

    expect(Scales::audit($s['tenant'], 'infant_ratio_rule', 'created'))->toHaveCount(2)
        ->and(Scales::audit($s['tenant'], 'infant_ratio_rule', 'updated'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'infant_ratio_rule', 'deleted'))->toHaveCount(1);
});

test('REQ-INF-001 api.md §1.4 RN-INF-05 RN-INF-08 OPEN-INF-29: el estado de ratio cuenta a la fecha y en total, y decide con el total', function (): void {
    $s = Inf::world('inf-status');
    Inf::mark($s);
    Inf::mark($s, 'INF2');
    Inf::band($s, $s['groupA']);
    $url = "/infant-ratio-status?academic_year={$s['year']->public_id}";

    // Grupo sin tramo (B) y tramo sin regla (A): sin control.
    Inf::send($s, 'GET', $url)->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.group.public_id', $s['groupA'])->assertJsonPath('data.0.age_band', '1-2')
        ->assertJsonPath('data.0.state', 'sin_control')->assertJsonPath('data.0.capacity', null)
        ->assertJsonPath('data.1.age_band', null)->assertJsonPath('data.1.state', 'sin_control');

    $rule = Inf::rule($s, 2);
    Inf::send($s, 'GET', $url)->assertOk()->assertJsonPath('data.0.state', 'con_plazas')->assertJsonPath('data.0.capacity', 2)
        ->assertJsonPath('data.0.open_exceptions', 0)->assertJsonPath('data.0.authorization_state', null);

    Inf::enroll($s, $s['groupA'], 'Uno');
    Inf::enroll($s, $s['groupA'], 'Dos', '2027-06-01');

    // A 2026-09-15 solo está la primera; el total (lo que cuenta el veto) llena el grupo.
    Inf::send($s, 'GET', "{$url}&date=2026-09-15")->assertOk()
        ->assertJsonPath('data.0.active_enrollments', 1)->assertJsonPath('data.0.total_active_enrollments', 2)->assertJsonPath('data.0.state', 'completo');

    Inf::send($s, 'PATCH', "/infant-ratio-rules/{$rule}", ['max_students_per_group' => 1])->assertOk();
    Inf::send($s, 'GET', $url)->assertOk()->assertJsonPath('data.0.state', 'excedido');

    $response = Inf::send($s, 'GET', "{$url}&date=2099-01-01")->assertStatus(422);
    expect(Scales::errorCode($response, 'date'))->toBe('inf.validation.date_in_future');
    Inf::send($s, 'GET', "{$url}&date=ayer")->assertStatus(422);
});
