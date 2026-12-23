<?php

use App\Modules\Backoffice\Application\AdminActionLogRecorder;
use App\Modules\Backoffice\Application\PlatformAdminManagementService;
use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\PlatformRole;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** REQ-BO-007, RN-BO-112 y RN-BO-113 (issue #971). */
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

/** Deja constancia, como lo hace el alta por API, de que `$actor` creó o restableció `$subject`. */
function boRecordControl(PlatformAdmin $actor, PlatformAdmin $subject, AdminActionLogAction $action = AdminActionLogAction::AdminCreado): void
{
    Auth::guard('platform')->setUser($actor);
    app(AdminActionLogRecorder::class)->record(action: $action, subjectPublicId: $subject->public_id);
    Auth::guard('platform')->forgetUser();
}

/**
 * `$requester` pide eliminar un centro y `$approver` intenta aprobarlo.
 *
 * @param  array{0: PlatformAdmin, 1: string}  $requester
 * @param  array{0: PlatformAdmin, 1: string}  $approver
 * @return array{0: TestResponse<Response>, 1: Tenant}
 */
function boRequestAndApproveDeletion(array $requester, array $approver): array
{
    $tenant = Tenant::factory()->create(['status' => 'en_baja']);
    $base = 'http://'.boPlatformHost().'/api/platform/v1';

    test()->actingAs($requester[0], 'platform');
    $publicId = boSensitiveClient(...$requester)->postJson("{$base}/tenants/{$tenant->public_id}/transitions", [
        'to_status' => 'eliminado',
        'reason' => 'Eliminación de prueba',
        'confirmation_name' => $tenant->name,
    ])->assertStatus(202)->json('data.public_id');

    resetSessionState();
    test()->actingAs($approver[0], 'platform');
    $response = boSensitiveClient(...$approver)->postJson("{$base}/dual-authorizations/{$publicId}/approval", []);

    return [$response, $tenant->refresh()];
}

test('#971 RN-BO-112: quien fue dado de alta por el solicitante no puede aprobar su solicitud', function (): void {
    $creator = boCreateEnrolledAdmin();
    $created = boCreateEnrolledAdmin();
    boRecordControl($creator[0], $created[0]);
    $created[0]->forceFill(['created_at' => now()->subDays(30)])->save();

    [$response, $tenant] = boRequestAndApproveDeletion($creator, $created);

    $response->assertStatus(409)->assertJsonPath('detail', __('bo.dual_auth.related_actor'));
    expect($tenant->status->value)->toBe('en_baja');
});

test('#971 RN-BO-112: tampoco al revés, ni a través de una cadena de altas', function (): void {
    $first = boCreateEnrolledAdmin();
    $second = boCreateEnrolledAdmin();
    $third = boCreateEnrolledAdmin();
    boRecordControl($first[0], $second[0]);
    boRecordControl($second[0], $third[0]);

    [$response] = boRequestAndApproveDeletion($third, $first);

    $response->assertStatus(409)->assertJsonPath('detail', __('bo.dual_auth.related_actor'));
});

test('#971 RN-BO-112: restablecer el MFA de otro administrador también les impide aprobarse', function (): void {
    $resetter = boCreateEnrolledAdmin();
    $reset = boCreateEnrolledAdmin();
    boRecordControl($resetter[0], $reset[0], AdminActionLogAction::AdminMfaRestablecido);

    [$response] = boRequestAndApproveDeletion($resetter, $reset);

    $response->assertStatus(409)->assertJsonPath('detail', __('bo.dual_auth.related_actor'));
});

test('#971 RN-BO-113: una cuenta recién dada de alta por otro administrador espera 72 horas para aprobar', function (): void {
    $creator = boCreateEnrolledAdmin();
    $requester = boCreateEnrolledAdmin();
    $approver = boCreateEnrolledAdmin();
    boRecordControl($creator[0], $approver[0]);
    $approver[0]->forceFill(['created_at' => now()->subHours(71)])->save();

    [$response] = boRequestAndApproveDeletion($requester, $approver);
    $response->assertStatus(409)->assertJsonPath('detail', __('bo.dual_auth.approver_too_new'));
});

// En otra prueba: el código TOTP de una cuenta no se admite dos veces (#954).
test('#971 RN-BO-113: pasadas las 72 horas, esa cuenta ya puede aprobar', function (): void {
    $creator = boCreateEnrolledAdmin();
    $requester = boCreateEnrolledAdmin();
    $approver = boCreateEnrolledAdmin();
    boRecordControl($creator[0], $approver[0]);
    $approver[0]->forceFill(['created_at' => now()->subHours(73)])->save();

    [$response, $tenant] = boRequestAndApproveDeletion($requester, $approver);
    $response->assertStatus(200);
    expect($tenant->status->value)->toBe('eliminado');
});

test('#971 RN-BO-112: el alta real por el servicio deja el vínculo que impide aprobar', function (): void {
    $creator = boCreateEnrolledAdmin();
    Auth::guard('platform')->setUser($creator[0]);
    $created = app(PlatformAdminManagementService::class)->create('nueva@example.com', 'Nueva', 'es-ES', PlatformRole::Superadministrador);
    Auth::guard('platform')->forgetUser();
    $secret = boCreateEnrolledAdmin();

    boRecordControl($created, $secret[0]);

    [$response] = boRequestAndApproveDeletion($creator, $secret);

    $response->assertStatus(409)->assertJsonPath('detail', __('bo.dual_auth.related_actor'));
});
