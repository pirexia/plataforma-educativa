<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Mail::fake();
    Queue::fake();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

// Issue #296 (REQ-CORE-005, INV-012).
test('issue #296 (INV-012): las exportaciones de usuarios y de auditoría tienen límite por usuario, con un cubo cada una', function (): void {
    config(['core.export_rate_limit.attempts' => 2]);
    [$tenant, $admin] = provisionCoreTenant('export-limit-a');
    [$other, $otherAdmin] = provisionCoreTenant('export-limit-b');

    foreach (['/users/exports' => [], '/audit-logs/exports' => ['format' => 'csv']] as $path => $body) {
        test()->actingAs($admin)->postJson(coreApiUrl($tenant->slug, $path), $body)->assertStatus(202);
        test()->actingAs($admin)->postJson(coreApiUrl($tenant->slug, $path), $body)->assertStatus(202);

        $limited = test()->actingAs($admin)->postJson(coreApiUrl($tenant->slug, $path), $body)->assertStatus(429);

        expect((int) $limited->headers->get('Retry-After'))->toBeGreaterThan(0)
            ->and($limited->json('type'))->toBe('urn:pge:error:too-many-requests')
            ->and($limited->json('detail'))->toContain('exportación');
    }

    // Otro centro no se ve afectado.
    resetSessionState();
    test()->actingAs($otherAdmin)->postJson(coreApiUrl($other->slug, '/users/exports'), [])->assertStatus(202);
});
