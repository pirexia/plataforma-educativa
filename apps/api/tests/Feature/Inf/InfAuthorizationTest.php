<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a2), api.md §1.7, funcional.md §13.2.2 punto 8 (`RN-INF-10`, `-11`, `OPEN-INF-35`), CA-INF-013, INV-001,
// INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Fecha civil del centro de prueba (zona por defecto) desplazada `$days` días. */
function infDay(int $days): string
{
    return CarbonImmutable::now('Europe/Madrid')->addDays($days)->toDateString();
}

/** @param  array<string, mixed>  $overrides */
function infAuthorization(array $overrides = []): array
{
    return $overrides + ['reference' => 'EXP-FICTICIO-1', 'issuing_body' => 'Organismo ficticio', 'valid_from' => infDay(-30), 'valid_until' => infDay(365)];
}

test('CA-INF-013 RN-INF-10: el estado se calcula; dentro del umbral es proxima_a_caducar, pasada la fecha caducada y antes del inicio no_iniciada', function (): void {
    $s = Inf::world('inf-auth-state');

    foreach ([
        'vigente sin fin' => [['valid_until' => null], 'vigente'],
        'fin lejano' => [['valid_until' => infDay(61)], 'vigente'],
        'en el umbral' => [['valid_until' => infDay(60)], 'proxima_a_caducar'],
        'último día' => [['valid_until' => infDay(0)], 'proxima_a_caducar'],
        'ayer' => [['valid_until' => infDay(-1)], 'caducada'],
        'empieza mañana' => [['valid_from' => infDay(1), 'valid_until' => infDay(20)], 'no_iniciada'],
        'empieza hoy' => [['valid_from' => infDay(0), 'valid_until' => null], 'vigente'],
    ] as $case => [$overrides, $state]) {
        $id = Inf::send($s, 'POST', '/infant-cycle-authorizations', infAuthorization($overrides))->assertCreated()
            ->assertJsonPath('state', $state)->json('public_id');
        expect(Inf::send($s, 'GET', "/infant-cycle-authorizations/{$id}")->assertOk()->json('state'))->toBe($state, $case);
    }

    foreach (['vigente' => 3, 'proxima_a_caducar' => 2, 'caducada' => 1, 'no_iniciada' => 1] as $state => $count) {
        Inf::send($s, 'GET', "/infant-cycle-authorizations?state={$state}")->assertOk()->assertJsonCount($count, 'data');
    }

    Inf::send($s, 'GET', '/infant-cycle-authorizations')->assertOk()->assertJsonCount(7, 'data');
    $response = Inf::send($s, 'GET', '/infant-cycle-authorizations?state=otro')->assertStatus(422);
    expect(Scales::errorCode($response, 'state'))->toBe('inf.validation.state_invalid');

    // El umbral es configuración por despliegue.
    config(['inf.authorization_expiry_warning_days' => 0]);
    Inf::send($s, 'GET', '/infant-cycle-authorizations?state=proxima_a_caducar')->assertOk()->assertJsonCount(1, 'data');
});

test('CA-INF-013 RN-INF-11: con la autorización caducada se sigue matriculando', function (): void {
    $s = Inf::world('inf-auth-free');
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 5);
    Inf::send($s, 'POST', '/infant-cycle-authorizations', infAuthorization(['valid_until' => infDay(-1)]))->assertCreated()->assertJsonPath('state', 'caducada');

    Inf::enroll($s, $s['groupA'], 'Primero');
});

test('CA-INF-013 INV-010 INV-003: alta, cambio y baja con validación y auditoría; notes no entra en el rastro', function (): void {
    $s = Inf::world('inf-auth-crud');

    foreach ([
        [['reference' => '  '], 'reference', 'inf.validation.reference_required'],
        [['reference' => str_repeat('a', 501)], 'reference', 'inf.validation.text_too_long'],
        [['issuing_body' => null], 'issuing_body', 'inf.validation.issuing_body_required'],
        [['issuing_body' => "Orga\x00nismo"], 'issuing_body', 'inf.validation.text_invalid'],
        [['valid_from' => '2026-02-30'], 'valid_from', 'inf.validation.valid_from_required'],
        [['valid_until' => 'mañana'], 'valid_until', 'inf.validation.valid_until_invalid'],
        [['valid_from' => '2026-10-02', 'valid_until' => '2026-10-01'], 'valid_until', 'inf.validation.validity_range_invalid'],
        [['notes' => str_repeat('a', 2001)], 'notes', 'inf.validation.text_too_long'],
        [['notes' => 5], 'notes', 'inf.validation.text_invalid'],
    ] as [$overrides, $field, $code]) {
        $response = Inf::send($s, 'POST', '/infant-cycle-authorizations', array_merge(infAuthorization(), $overrides))->assertStatus(422);
        expect(Scales::errorCode($response, $field))->toBe($code);
    }

    $id = Inf::send($s, 'POST', '/infant-cycle-authorizations', infAuthorization([
        'valid_from' => '2026-09-01', 'valid_until' => '2027-08-31', 'notes' => " Nota reservada\ncon dos líneas ",
    ]))->assertCreated()
        ->assertHeader('Location')
        ->assertJsonPath('valid_from', '2026-09-01')->assertJsonPath('valid_until', '2027-08-31')
        ->assertJsonPath('notes', "Nota reservada\ncon dos líneas")
        ->json('public_id');

    // El rango se valida contra lo guardado.
    $response = Inf::send($s, 'PATCH', "/infant-cycle-authorizations/{$id}", ['valid_until' => '2026-08-31'])->assertStatus(422);
    expect(Scales::errorCode($response, 'valid_until'))->toBe('inf.validation.validity_range_invalid');
    Inf::send($s, 'PATCH', "/infant-cycle-authorizations/{$id}", ['valid_from' => '2027-09-01'])->assertStatus(422);
    Inf::send($s, 'PATCH', "/infant-cycle-authorizations/{$id}", ['reference' => 'EXP-FICTICIO-2', 'valid_until' => null, 'notes' => ''])->assertOk()
        ->assertJsonPath('reference', 'EXP-FICTICIO-2')->assertJsonPath('valid_until', null)->assertJsonPath('notes', null)
        ->assertJsonPath('issuing_body', 'Organismo ficticio');
    Inf::send($s, 'PATCH', '/infant-cycle-authorizations/01ZZZZZZZZZZZZZZZZZZZZZZZZ', ['reference' => ''])->assertNotFound();
    Inf::send($s, 'DELETE', "/infant-cycle-authorizations/{$id}")->assertNoContent();
    Inf::send($s, 'GET', "/infant-cycle-authorizations/{$id}")->assertNotFound();

    expect(Scales::audit($s['tenant'], 'infant_cycle_authorization', 'created'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'infant_cycle_authorization', 'updated'))->toHaveCount(1)
        ->and(Scales::audit($s['tenant'], 'infant_cycle_authorization', 'deleted'))->toHaveCount(1)
        ->and(json_encode(Scales::audit($s['tenant'], 'infant_cycle_authorization')->map->getAttributes()->all()))->toContain('EXP-FICTICIO-2')->not->toContain('Nota reservada')
        ->and(Tt::count($s['tenant'], 'infant_cycle_authorizations', false))->toBe(1)
        ->and(Tt::count($s['tenant'], 'infant_cycle_authorizations'))->toBe(0);
});

test('CA-INF-013 INV-002: leer no permite escribir, sin permiso es 403 y con inf sin contratar toda ruta es 403', function (): void {
    $s = Inf::world('inf-auth-perm');
    $id = Inf::send($s, 'POST', '/infant-cycle-authorizations', infAuthorization())->assertCreated()->json('public_id');
    $reader = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'lee', ['ciclo_infantil.leer']);
    $approver = AlumTestHelpers::userWith($s['tenant'], $s['admin'], 'aprueba', ['ciclo_infantil.aprobar']);

    Inf::send($s, 'GET', '/infant-cycle-authorizations', [], $reader)->assertOk();
    Inf::send($s, 'GET', "/infant-cycle-authorizations/{$id}", [], $reader)->assertOk();

    foreach ([['POST', '/infant-cycle-authorizations'], ['PATCH', "/infant-cycle-authorizations/{$id}"], ['DELETE', "/infant-cycle-authorizations/{$id}"]] as [$method, $path]) {
        Inf::send($s, $method, $path, infAuthorization(), $reader)->assertForbidden();
        Inf::send($s, $method, $path, infAuthorization(), $approver)->assertForbidden();
    }

    Inf::send($s, 'GET', '/infant-cycle-authorizations', [], $approver)->assertForbidden();

    DB::connection('pgsql_platform')->table('module_subscriptions')->where('tenant_id', $s['tenant']->id)->where('module_code', 'inf')->update(['enabled' => false]);
    app()->forgetScopedInstances();
    Cache::flush();
    Inf::send($s, 'GET', '/infant-cycle-authorizations')->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
});

test('CA-INF-013 INV-001: otro centro no lee, cambia, borra ni lista las autorizaciones', function (): void {
    $a = Inf::world('inf-auth-a');
    $id = Inf::send($a, 'POST', '/infant-cycle-authorizations', infAuthorization())->assertCreated()->json('public_id');
    $b = Inf::world('inf-auth-b');

    Inf::send($b, 'GET', "/infant-cycle-authorizations/{$id}")->assertNotFound();
    Inf::send($b, 'PATCH', "/infant-cycle-authorizations/{$id}", ['reference' => 'Robada'])->assertNotFound();
    Inf::send($b, 'DELETE', "/infant-cycle-authorizations/{$id}")->assertNotFound();
    Inf::send($b, 'GET', '/infant-cycle-authorizations')->assertOk()->assertJsonCount(0, 'data');
    Inf::send($a, 'GET', "/infant-cycle-authorizations/{$id}")->assertOk()->assertJsonPath('reference', 'EXP-FICTICIO-1');
});
