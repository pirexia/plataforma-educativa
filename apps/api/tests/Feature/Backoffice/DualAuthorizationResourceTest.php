<?php

use App\Modules\Backoffice\Domain\DualAuthorizationAction;
use App\Modules\Backoffice\Domain\DualAuthorizationStatus;
use App\Modules\Backoffice\Domain\Models\DualAuthorization;
use Illuminate\Support\Facades\DB;

// REQ-BO-007, api.md §2.8: `requested_by` y `approved_by` salen en listado, detalle y resolución, sin N+1.

beforeEach(function (): void {
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1/dual-authorizations';
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['dual_authorizations', 'platform_admin_sessions', 'platform_admin_mfa_factors', 'platform_admin_roles',
        'platform_admins', 'platform_ip_allowlist'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
});

function resourceAuthorization(int $requester, ?int $approver = null): DualAuthorization
{
    return DualAuthorization::create([
        'action' => DualAuthorizationAction::TenantEliminar,
        'payload' => ['tenant_public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'],
        'payload_fingerprint' => bin2hex(random_bytes(32)),
        'reason' => 'motivo de prueba',
        'requested_by' => $requester,
        'requested_at' => now(),
        'expires_at' => now()->addDay(),
        'status' => $approver === null ? DualAuthorizationStatus::Pendiente : DualAuthorizationStatus::Ejecutada,
        'approved_by' => $approver,
        'approved_at' => $approver === null ? null : now(),
        'executed_at' => $approver === null ? null : now(),
    ]);
}

test('REQ-BO-007: listado y detalle traen requested_by y approved_by sin una consulta por fila', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    [$requester] = boCreateEnrolledAdmin();
    $pending = resourceAuthorization($requester->id);
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    $count = function () use ($client): int {
        DB::connection('pgsql_platform')->enableQueryLog();
        DB::connection('pgsql_platform')->flushQueryLog();
        $client->getJson($this->base)->assertOk();

        return count(DB::connection('pgsql_platform')->getQueryLog());
    };

    $one = $count();

    foreach (range(1, 3) as $ignored) {
        [$extraRequester] = boCreateEnrolledAdmin();
        [$approver] = boCreateEnrolledAdmin();
        resourceAuthorization($extraRequester->id, $approver->id);
    }

    // Con aprobadores hay una consulta más (la carga de `approver`), no una por fila.
    expect($count())->toBeLessThanOrEqual($one + 1);

    $rows = collect($client->getJson($this->base)->json('data'));

    expect($rows->firstWhere('public_id', $pending->public_id)['requested_by'])->toBe($requester->public_id)
        ->and($rows->whereNotNull('approved_by'))->toHaveCount(3);

    $client->getJson("{$this->base}/{$pending->public_id}")->assertOk()->assertJsonPath('requested_by', $requester->public_id);
});

test('REQ-BO-007: la respuesta del rechazo trae requested_by', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    [$requester] = boCreateEnrolledAdmin();
    $pending = resourceAuthorization($requester->id);

    $this->actingAs($admin, 'platform');

    boSensitiveClient($admin, $secret)
        ->postJson("{$this->base}/{$pending->public_id}/rejection", ['resolution_reason' => 'no procede'])
        ->assertOk()
        ->assertJsonPath('requested_by', $requester->public_id);
});

test('REQ-BO-007 (#953): una ejecución fallida guarda un código estable, nunca el mensaje de la excepción', function (): void {
    [$admin, $secret] = boCreateEnrolledAdmin();
    [$requester] = boCreateEnrolledAdmin();
    $pending = resourceAuthorization($requester->id);
    $this->actingAs($admin, 'platform');
    $client = boSensitiveClient($admin, $secret);

    // El tenant del payload no existe: la ejecución lanza y la solicitud queda `fallida`.
    $client->postJson("{$this->base}/{$pending->public_id}/approval", ['resolution_reason' => 'adelante'])->assertStatus(409);

    expect($pending->refresh()->status)->toBe(DualAuthorizationStatus::Fallida)
        ->and($pending->execution_error)->toBe('execution_failed');

    // Filas anteriores al arreglo: el texto en crudo no sale por la API.
    $pending->forceFill(['execution_error' => 'SQLSTATE[23505]: select * from secreto'])->save();

    $client->getJson("{$this->base}/{$pending->public_id}")->assertOk()->assertJsonPath('execution_error', 'execution_failed');
});
