<?php

use App\Modules\Calif\Application\CalifScopeService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001, INV-001, INV-002 (issue #1068): el memo de cursos con evaluaciones va por centro.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('INV-001 INV-002: la misma instancia no arrastra los cursos con evaluaciones de otro centro (issue #1068)', function (): void {
    $a = Calif::world('calif-memo-a');
    $b = Calif::world('calif-memo-b');
    $service = app(CalifScopeService::class);
    $years = fn (array $s): array => app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => (fn (): array => $this->yearIds())->call($service));

    expect($years($a))->toBe([(int) $a['year']->id])
        ->and($years($b))->toBe([(int) $b['year']->id]);
});
