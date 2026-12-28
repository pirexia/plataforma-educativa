<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a1), funcional.md §6, §7.5, CA-INF-015, RN-ACAD-21, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-INF-015: acad no borra una etapa marcada ni un grupo con tramo, y el motivo es el dependiente de inf', function (): void {
    $s = Inf::world('inf-veto');
    // Etapa marcada sin cursos y grupo con tramo sin otros dependientes: solo `inf` puede vetar (§13.1.2 punto 5).
    $mark = Inf::mark($s, 'INF2');
    Inf::mark($s);
    $band = Inf::band($s, $s['groupA']);

    Inf::send($s, 'DELETE', "/education-levels/{$s['levels']['INF2']}")->assertStatus(409)
        ->assertJsonPath('errors.dependents.0.params.dependents', ['infant_cycle_levels']);
    Inf::send($s, 'DELETE', "/groups/{$s['groupA']}")->assertStatus(409)
        ->assertJsonPath('errors.dependents.0.params.dependents', ['infant_groups']);

    Inf::send($s, 'DELETE', "/infant-groups/{$band}")->assertNoContent();
    Inf::send($s, 'DELETE', "/infant-cycle-levels/{$mark}")->assertNoContent();
    Inf::send($s, 'DELETE', "/groups/{$s['groupA']}")->assertNoContent();
    Inf::send($s, 'DELETE', "/education-levels/{$s['levels']['INF2']}")->assertNoContent();
});

test('#1143 CA-INF-015: con inf sin contratar sus vetos siguen actuando', function (): void {
    $s = Inf::world('inf-veto-off');
    Inf::mark($s, 'INF2');
    DB::connection('pgsql_platform')->table('module_subscriptions')->where('tenant_id', $s['tenant']->id)->where('module_code', 'inf')->update(['enabled' => false]);
    Cache::forget('modules:inf:enabled');
    app()->forgetScopedInstances();
    Cache::flush();

    Inf::send($s, 'DELETE', "/education-levels/{$s['levels']['INF2']}")->assertStatus(409)
        ->assertJsonPath('errors.dependents.0.params.dependents', ['infant_cycle_levels']);
});
