<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

// Issue #117 (REQ-AUTH-003).
test('issue #117 (REQ-AUTH-003): las tres rutas de /mfa-exemptions comparten un límite por usuario', function (): void {
    config(['auth-local.rate_limits.mfa_exemption_admin.max' => 3]);
    [$tenant, $admin] = provisionCoreTenant('mfa-exemption-limit');

    $url = coreApiUrl($tenant->slug, '/mfa-exemptions');

    test()->actingAs($admin)->getJson($url)->assertOk();
    // Las escrituras cuentan aunque acaben en 404.
    test()->actingAs($admin)->postJson($url, ['user' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'reason' => 'Motivo de prueba suficiente', 'expires_at' => now()->addDays(5)->toIso8601String()])->assertStatus(404);
    test()->actingAs($admin)->deleteJson($url.'/01ARZ3NDEKTSV4RRFFQ69G5FAV')->assertStatus(404);

    foreach ([fn () => test()->getJson($url), fn () => test()->deleteJson($url.'/01ARZ3NDEKTSV4RRFFQ69G5FAV')] as $request) {
        test()->actingAs($admin);
        $limited = $request()->assertStatus(429);
        expect((int) $limited->headers->get('Retry-After'))->toBeGreaterThan(0);
    }
});
