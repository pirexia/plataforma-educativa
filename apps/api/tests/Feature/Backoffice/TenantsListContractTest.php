<?php

use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\AdminActionLogActorType;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// REQ-BO-001 (#933) y REQ-BO-007 (#1029), api.md §3.3: un filtro conocido con valor inválido es 422.

beforeEach(function (): void {
    boAllowCurrentTestIp();
    $this->base = 'http://'.boPlatformHost().'/api/platform/v1';
    [$admin] = boCreateEnrolledAdmin();
    $this->actingAs($admin, 'platform');
});

afterEach(function (): void {
    DB::connection('pgsql_owner')->statement('TRUNCATE admin_action_logs');

    foreach (['platform_admin_sessions', 'platform_admin_mfa_factors', 'platform_admin_roles', 'platform_admin_invitations', 'platform_admins', 'platform_ip_allowlist', 'tenants'] as $table) {
        DB::connection('pgsql_platform')->table($table)->delete();
    }

    Cache::flush();
});

test('REQ-BO-001 (#933): parámetros inválidos de GET /tenants son 422', function (string $query): void {
    $this->getJson("{$this->base}/tenants?{$query}")->assertStatus(422);
})->with([
    'status=borrado', 'status=activo,x', 'status[]=activo', 'sort=slug', 'sort=--name', 'provisioning=completado',
    'grace_expired=quizas', 'per_page=101', 'per_page=0', 'page=0',
]);

test('REQ-BO-001 (#933): 25 por página por omisión, máximo 100 y orden admitido', function (): void {
    Tenant::factory()->count(26)->create(['status' => 'activo']);

    $this->getJson("{$this->base}/tenants")->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.per_page', 25);
    $this->getJson("{$this->base}/tenants?per_page=100&sort=-status&status=activo,suspendido")->assertOk()->assertJsonCount(26, 'data');
});

test('REQ-BO-001 (#933): provisioning distingue en curso de fallido', function (): void {
    $pending = Tenant::factory()->create(['status' => 'en_alta']);
    $failed = Tenant::factory()->create(['status' => 'en_alta']);
    Tenant::factory()->create(['status' => 'activo']);
    AdminActionLog::create([
        'public_id' => (string) Str::ulid(), 'occurred_at' => now(), 'actor_type' => AdminActionLogActorType::System,
        'affected_tenant_id' => $failed->id, 'action' => AdminActionLogAction::TenantAprovisionamientoFallido,
        'subject_type' => 'tenant', 'subject_public_id' => $failed->public_id, 'reason' => 'semilla', 'request_id' => (string) Str::ulid(),
    ]);

    $ids = fn (string $state) => $this->getJson("{$this->base}/tenants?provisioning={$state}")->assertOk()->json('data.*.public_id');

    expect($ids('en_curso'))->toBe([$pending->public_id])
        ->and($ids('fallido'))->toBe([$failed->public_id]);
});

test('REQ-BO-007 (#1029): una fecha del año 0 es 422 y no un 500', function (string $path): void {
    $this->getJson("{$this->base}{$path}=0000-01-01")->assertStatus(422);
})->with(['/admin-action-logs?occurred_at_from', '/admin-action-logs?occurred_at_to', '/metrics/platform?occurred_at_from']);
