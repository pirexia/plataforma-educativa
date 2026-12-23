<?php

use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\PlatformAdminSession;
use App\Modules\Backoffice\Domain\Models\TenantLifecycleEvent;
use App\Modules\Backoffice\Infrastructure\Jobs\ProvisionTenant;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// REQ-BO-007 y REQ-BO-004: issues #968, #984, #1010 y #1011.

beforeEach(function (): void {
    Mail::fake();
    syncRegistryOnce();
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1';
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');
    DB::connection('pgsql_owner')->statement('TRUNCATE tenant_lifecycle_events');

    foreach ([
        'failed_jobs', 'dual_authorizations', 'platform_sessions', 'platform_admin_sessions', 'platform_admin_mfa_challenges',
        'platform_admin_mfa_recovery_codes', 'platform_admin_mfa_factors', 'platform_admin_roles',
        'platform_admin_invitations', 'platform_admins', 'platform_ip_allowlist', 'tenants',
    ] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }

    Cache::flush();
});

test('REQ-BO-007 (#968): un fallo en cola no guarda el mensaje de la excepción y las filas antiguas se redactan', function (): void {
    $tenant = Tenant::factory()->create(['status' => 'en_alta']);
    $job = new ProvisionTenant(
        $tenant->public_id,
        (new ReflectionClass(TenantInitialSettings::class))->newInstanceWithoutConstructor(),
        (new ReflectionClass(TenantAdministrator::class))->newInstanceWithoutConstructor(),
    );
    $job->failed(new RuntimeException('SQLSTATE: insert into people values (secreto)'));

    $log = AdminActionLog::query()->where('action', AdminActionLogAction::TenantAprovisionamientoFallido->value)->sole();
    expect($log->context['error'])->toBe('provisioning_failed')
        ->and($log->context['exception'])->toBe(RuntimeException::class);

    $old = new AdminActionLog(['context' => ['error' => 'SQLSTATE secreto', 'failed' => [['tenant_public_id' => 'x', 'error' => 'SQLSTATE otro']]]]);
    expect($old->publicContext())->toBe(['error' => 'redacted', 'failed' => [['tenant_public_id' => 'x', 'error' => 'redacted']]]);

    [$actor] = boCreateEnrolledAdmin();
    $this->actingAs($actor, 'platform');
    $this->getJson("{$this->base}/tenants/{$tenant->public_id}/admin-action-logs")
        ->assertOk()->assertJsonPath('data.0.context.error', 'provisioning_failed');
});

test('REQ-BO-007 (#984): retirar un rol cierra la sesión y deja sesion.cerrada; conceder otro no', function (): void {
    [$actor, $actorSecret] = boCreateEnrolledAdmin();
    [$target] = boCreateEnrolledAdmin('soporte');
    $session = PlatformAdminSession::create([
        'platform_admin_id' => $target->id, 'session_id' => null, 'ip_address' => '127.0.0.1',
        'user_agent' => 'pest', 'started_at' => now(), 'last_seen_at' => now(),
    ]);
    $closed = fn (): int => AdminActionLog::query()
        ->where('action', AdminActionLogAction::SesionCerrada->value)->where('subject_public_id', $target->public_id)->count();

    $this->actingAs($actor, 'platform');
    $client = boSensitiveClient($actor, $actorSecret);
    $client->putJson("{$this->base}/admins/{$target->public_id}/roles", ['roles' => ['soporte', 'comercial'], 'reason' => 'amplía'])
        ->assertSuccessful();
    expect($session->refresh()->ended_at)->toBeNull()->and($closed())->toBe(0);

    $client->putJson("{$this->base}/admins/{$target->public_id}/roles", ['roles' => ['comercial'], 'reason' => 'recorta'])
        ->assertSuccessful();
    expect($session->refresh()->ended_at)->not->toBeNull()->and($closed())->toBe(1);
});

test('REQ-BO-007 (#1011, RN-BO-20): no se ejecuta una solicitud cuyos parámetros no casan con su huella', function (bool $tamper): void {
    $tenant = Tenant::factory()->create(['status' => 'activo']);
    [$requester, $requesterSecret] = boCreateEnrolledAdmin();
    [$approver, $approverSecret] = boCreateEnrolledAdmin();
    $transitions = "{$this->base}/tenants/{$tenant->public_id}/transitions";

    $this->actingAs($requester, 'platform');
    $client = boSensitiveClient($requester, $requesterSecret);
    $client->postJson($transitions, ['to_status' => 'en_baja', 'reason' => 'Baja sintética'])->assertSuccessful();
    $publicId = $client->postJson($transitions, ['to_status' => 'eliminado', 'reason' => 'Eliminación', 'confirmation_name' => $tenant->name])
        ->assertStatus(202)->json('data.public_id');

    if ($tamper) {
        DB::connection('pgsql_platform')->table('dual_authorizations')->where('public_id', $publicId)
            ->update(['payload_fingerprint' => hash('sha256', 'otra cosa')]);
    }

    resetSessionState();
    $this->actingAs($approver, 'platform');
    boSensitiveClient($approver, $approverSecret)->postJson("{$this->base}/dual-authorizations/{$publicId}/approval", [])
        ->assertStatus($tamper ? 409 : 200);

    expect(Tenant::withTrashed()->findOrFail($tenant->id)->status->value)->toBe($tamper ? 'en_baja' : 'eliminado');
})->with(['manipulada' => true, 'íntegra' => false]);

test('REQ-BO-004 (#1010): «hasta» con una fecha sola incluye ese día entero', function (): void {
    [$actor] = boCreateEnrolledAdmin();
    $this->actingAs($actor, 'platform');
    $tenant = Tenant::factory()->create(['status' => 'activo']);

    DB::connection('pgsql_platform')->table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
        'payload' => json_encode(['tenant_id' => $tenant->id, 'displayName' => 'X']), 'exception' => 'x',
        'failed_at' => '2026-03-10 23:59:59',
    ]);
    TenantLifecycleEvent::create([
        'affected_tenant_id' => $tenant->id, 'from_status' => null, 'to_status' => TenantStatus::EnAlta,
        'reason' => 'Alta de prueba', 'occurred_at' => '2026-03-10 23:59:59.500000', 'performed_by' => null,
    ]);

    $url = "{$this->base}/tenants/{$tenant->public_id}/failed-jobs";
    $this->getJson("{$url}?failed_at_to=2026-03-10")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("{$url}?failed_at_to=2026-03-09")->assertOk()->assertJsonCount(0, 'data');

    $this->getJson("{$this->base}/metrics/platform?occurred_at_from=2026-03-10&occurred_at_to=2026-03-10")
        ->assertOk()->assertJsonPath('created', 1)->assertJsonPath('period.to', '2026-03-10');
});

test('REQ-BO-007 (#984): bo:reset-mfa también deja sesion.cerrada', function (): void {
    [$admin] = boCreateEnrolledAdmin();
    PlatformAdminSession::create([
        'platform_admin_id' => $admin->id, 'session_id' => null, 'ip_address' => '127.0.0.1',
        'user_agent' => 'pest', 'started_at' => now(), 'last_seen_at' => now(),
    ]);

    $this->artisan('bo:reset-mfa', ['email' => $admin->email])->assertSuccessful();

    expect(AdminActionLog::query()->where('action', AdminActionLogAction::SesionCerrada->value)
        ->where('subject_public_id', $admin->public_id)->count())->toBe(1);
});

test('REQ-BO-007 (#1010): un «hasta» mal formado en el registro de acciones es un 422', function (string $query): void {
    [$actor] = boCreateEnrolledAdmin();
    $this->actingAs($actor, 'platform');

    $this->getJson("{$this->base}/admin-action-logs?{$query}")->assertStatus(422);
})->with(['occurred_at_to[]=x', 'occurred_at_to=2026-02-30']);
