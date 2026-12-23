<?php

use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** REQ-BO-001, REQ-BO-007, `RN-BO-20` (issue #974). */
beforeEach(function (): void {
    Mail::fake();
    syncRegistryOnce();
    boAllowCurrentTestIp();
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');
    DB::connection('pgsql_owner')->statement('TRUNCATE tenant_lifecycle_events');
    foreach ([
        'dual_authorizations', 'platform_admin_sessions', 'platform_admin_mfa_challenges',
        'platform_admin_mfa_recovery_codes', 'platform_admin_mfa_factors', 'platform_admin_roles',
        'platform_admin_invitations', 'platform_admins', 'platform_ip_allowlist', 'tenants',
    ] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }
    Cache::flush();
});

test('#974: una solicitud de eliminación no sobrevive a un rescate seguido de otra baja', function (): void {
    $tenant = Tenant::factory()->create(['status' => 'activo']);
    [$requester, $requesterSecret] = boCreateEnrolledAdmin();
    [$approver, $approverSecret] = boCreateEnrolledAdmin();
    $url = 'http://'.boPlatformHost().'/api/platform/v1';
    $transitions = "{$url}/tenants/{$tenant->public_id}/transitions";

    $this->actingAs($requester, 'platform');
    $client = boSensitiveClient($requester, $requesterSecret);
    $client->postJson($transitions, ['to_status' => 'en_baja', 'reason' => 'Baja sintética'])->assertSuccessful();
    $publicId = $client->postJson($transitions, ['to_status' => 'eliminado', 'reason' => 'Eliminación', 'confirmation_name' => $tenant->name])
        ->assertStatus(202)->json('data.public_id');
    $client->postJson($transitions, ['to_status' => 'activo', 'reason' => 'Rescate'])->assertSuccessful();
    $client->postJson($transitions, ['to_status' => 'en_baja', 'reason' => 'Otra baja'])->assertSuccessful();

    resetSessionState();
    $this->actingAs($approver, 'platform');
    boSensitiveClient($approver, $approverSecret)->postJson("{$url}/dual-authorizations/{$publicId}/approval", [])
        ->assertStatus(409);

    expect($tenant->refresh()->status->value)->toBe('en_baja');
});
