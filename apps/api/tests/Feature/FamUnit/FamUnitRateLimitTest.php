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

// Issue #470 (REQ-FAM-UNIT).
test('issue #470 (REQ-FAM-UNIT): las rutas del módulo comparten un freno por centro y usuario que responde 429 con Retry-After', function (): void {
    config(['fam_unit.rate_limit.attempts' => 3]);
    [$tenant, $admin] = provisionCoreTenant('famunit-limit-a');
    [$other, $otherAdmin] = provisionCoreTenant('famunit-limit-b');
    contractModule($tenant, 'fam_unit');
    contractModule($other, 'fam_unit');

    foreach (['/family-units', '/guardians', '/guardian-links'] as $path) {
        test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, $path))->assertOk();
    }

    foreach (['/family-units', '/guardians', '/guardian-links'] as $path) {
        $limited = test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, $path))->assertStatus(429);

        expect((int) $limited->headers->get('Retry-After'))->toBeGreaterThan(0)
            ->and($limited->json('type'))->toBe('urn:pge:error:too-many-requests')
            ->and($limited->json('detail'))->toContain('familias');
    }

    // No es un limitador global: las rutas de otros módulos siguen respondiendo.
    test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, '/users'))->assertOk();

    resetSessionState();
    test()->actingAs($otherAdmin)->getJson(coreApiUrl($other->slug, '/family-units'))->assertOk();
});
