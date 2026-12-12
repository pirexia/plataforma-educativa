<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AutonomousExitHelpers as Exits;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\PrlTestHelpers as Prl;

// REQ-PRL-004, REQ-FAM-UNIT-005 (1.14d-a; funcional.md RN-PRL-24 c, «DERIVADA ampliada, aprobada el 2026-12-12»): la restitución de un
// vínculo NO revive la autorización antigua; la retirada es automática y definitiva. CA-PRL-060; RN-PRL-26; INV-001, INV-003, INV-015.

beforeEach(function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'files.disk' => null]);
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array{status: ?string, notes: ?string, by: ?int} la autorización tal como está en base. */
function restitutionRow(array $f, string $publicId): array
{
    $row = Fam::row($f['tenant'], 'autonomous_exit_authorizations', $publicId);

    return ['status' => $row->withdrawn_at === null ? 'vigente' : 'retirada', 'notes' => $row->withdrawal_notes, 'by' => $row->withdrawn_by === null ? null : (int) $row->withdrawn_by];
}

/** El 422 genérico de la puerta, sin escribir nada. */
function restitutionRefused(array $f): array
{
    $response = Prl::autonomousExit($f)->assertStatus(422);
    expect(Prl::errorCode($response, 'exit_mode'))->toBe('prl.movement.autonomous_exit_not_authorized');

    return collect($response->json())->except(['instance', 'request_id', 'trace_id'])->all();
}

test('CA-PRL-060 RN-PRL-24 RN-PRL-26: revocar al tutor retira la autorización; levantar la revocación no la revive (422 idéntico) hasta crear una nueva, que sí vale', function (): void {
    $f = Prl::autonomousDoor('prl-rest-rev');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $old = Exits::registerExit($f)->assertCreated()->json('public_id');
    $baseline = null;

    Prl::autonomousExit($f)->assertCreated();
    Fam::call($tenant, $admin, 'post', "/guardian-links/{$f['links'][0]}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();

    expect(restitutionRow($f, $old))->toBe(['status' => 'retirada', 'notes' => 'guardian_link_revoked', 'by' => $admin->id]);
    $baseline = restitutionRefused($f);

    Fam::call($tenant, $admin, 'delete', "/guardian-links/{$f['links'][0]}/revocation")->assertOk()->assertJsonPath('status', 'activo');

    // El vínculo vuelve a estar vivo, activo y con representación (RN-PRL-24 c), pero la autorización antigua sigue retirada.
    expect(restitutionRow($f, $old)['status'])->toBe('retirada')
        ->and(restitutionRefused($f))->toBe($baseline);
    Prl::call($tenant, $f['conserje'], 'get', "/door/students/{$f['people'][0]->public_id}/pickup-list")->assertOk()->assertJsonPath('meta.autonomous_exit_allowed', false);

    // Una nueva, firmada tras la restitución, sí vale (el índice único parcial ya no la bloquea).
    $new = Exits::registerExit($f)->assertCreated()->json('public_id');
    expect($new)->not->toBe($old);
    Prl::autonomousExit($f)->assertCreated()->assertJsonPath('autonomous_exit_authorization', $new);
});

test('CA-PRL-060 RN-PRL-24: perder la representación legal retira la autorización; recuperarla no la revive, y la nueva sí vale', function (): void {
    $f = Prl::autonomousDoor('prl-rest-rep');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $old = Exits::registerExit($f)->assertCreated()->json('public_id');

    Fam::call($tenant, $admin, 'patch', "/guardian-links/{$f['links'][0]}", ['is_legal_guardian' => false])->assertOk();
    expect(restitutionRow($f, $old))->toBe(['status' => 'retirada', 'notes' => 'guardian_legal_representation_lost', 'by' => $admin->id]);
    $baseline = restitutionRefused($f);

    Fam::call($tenant, $admin, 'patch', "/guardian-links/{$f['links'][0]}", ['is_legal_guardian' => true])->assertOk();
    expect(restitutionRow($f, $old)['status'])->toBe('retirada')
        ->and(restitutionRefused($f))->toBe($baseline);

    $new = Exits::registerExit($f)->assertCreated()->json('public_id');
    Prl::autonomousExit($f)->assertCreated()->assertJsonPath('autonomous_exit_authorization', $new);
});

test('CA-PRL-060 RN-PRL-24: dar de baja el vínculo retira la autorización; un cambio que no quita la representación no retira nada', function (): void {
    $f = Prl::autonomousDoor('prl-rest-baja');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $old = Exits::registerExit($f)->assertCreated()->json('public_id');

    // Editar otros atributos o «desmarcar» una representación que ya no se pierde no retira.
    Fam::call($tenant, $admin, 'patch', "/guardian-links/{$f['links'][0]}", ['relationship' => 'tutor_legal', 'is_legal_guardian' => true])->assertOk();
    expect(restitutionRow($f, $old)['status'])->toBe('vigente');
    Prl::autonomousExit($f)->assertCreated();

    Fam::call($tenant, $admin, 'delete', "/guardian-links/{$f['links'][0]}")->assertNoContent();
    expect(restitutionRow($f, $old))->toBe(['status' => 'retirada', 'notes' => 'guardian_link_deleted', 'by' => $admin->id]);
    restitutionRefused($f);
});

test('CA-PRL-060 INV-003 INV-001: la retirada automática se audita, no toca la autorización de otro alumno ni la de otro centro', function (): void {
    $f = Prl::autonomousDoor('prl-rest-aud');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    // Otro tutor del mismo alumno, que no dio ninguna autorización.
    $otherGuardian = Exits::guardian($tenant, $admin, 'otrotutor', $f['unit']);
    $otherLink = Fam::link($tenant, $admin, $otherGuardian, $f['people'][0], ['is_legal_guardian' => true, 'relationship' => 'padre'])->assertCreated()->json('public_id');
    $mine = Exits::registerExit($f)->assertCreated()->json('public_id');
    $other = Prl::autonomousDoor('prl-rest-aud-b');
    $theirs = Exits::registerExit($other)->assertCreated()->json('public_id');

    expect(count(Fam::audit($tenant, 'autonomous_exit_authorization', 'updated')))->toBe(0);

    // Revocar un vínculo ajeno a la autorización (otro tutor del mismo alumno) no la retira.
    Fam::call($tenant, $admin, 'post', "/guardian-links/{$otherLink}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    expect(restitutionRow($f, $mine)['status'])->toBe('vigente');

    Fam::call($tenant, $admin, 'post', "/guardian-links/{$f['links'][0]}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();

    expect(restitutionRow($f, $mine)['status'])->toBe('retirada')
        ->and(restitutionRow($other, $theirs)['status'])->toBe('vigente')
        ->and(count(Fam::audit($tenant, 'autonomous_exit_authorization', 'updated')))->toBe(1)
        ->and(json_encode(Fam::audit($tenant, 'autonomous_exit_authorization', 'updated')))->toContain('withdrawn_at');
});

test('CA-PRL-060 RN-FAM-UNIT-94: la baja del tutor retira la autorización que dio sus vínculos (motivo guardian_deleted) y la puerta la rechaza', function (): void {
    $f = Prl::autonomousDoor('prl-rest-tutor');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $old = Exits::registerExit($f)->assertCreated()->json('public_id');
    Prl::autonomousExit($f)->assertCreated();

    Fam::call($tenant, $admin, 'delete', "/guardians/{$f['guardian']}")->assertOk();

    expect(restitutionRow($f, $old))->toBe(['status' => 'retirada', 'notes' => 'guardian_deleted', 'by' => $admin->id]);
    restitutionRefused($f);
});
