<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

// REQ-SEED con REQ-INF-004 (1.18-d, funcional.md §13.5.5): bloque `adaptacion_infantil`. RN-SEED-14, -22, INV-001, INV-003.

const SEED_ADAPTATION_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado,familias,adaptacion_infantil';

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('REQ-INF-004 RN-SEED-14 INV-003: el 0-3 del centro concertado queda con planes publicados con evolución y alguno en borrador, auditados', function (): void {
    Mail::fake();
    [$code, $output] = seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--profiles' => 'demo-concertado', '--blocks' => SEED_ADAPTATION_BLOCKS, '--sync' => true]);

    // El verificador del bloque corre dentro del comando.
    expect($output)->not->toContain('adaptacion_infantil.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    expect(DB::table('jobs')->count())->toBe(0);

    $platform = DB::connection('pgsql_platform');
    $tenant = $platform->table('tenants')->where('slug', 'demo-concertado')->first();
    $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);

    expect($of('infant_adaptation_plans')->where('status', 'publicado')->count())->toBeGreaterThan(0)
        ->and($of('infant_adaptation_plans')->where('status', 'borrador')->count())->toBeGreaterThan(0)
        ->and($of('infant_adaptation_plan_days')->whereNotNull('evolution')->count())->toBeGreaterThan(0)
        ->and($of('audit_logs')->where('auditable_type', 'infant_adaptation_plan')->where('event', 'created')->where('actor_type', 'console')->count())
        ->toBe($of('infant_adaptation_plans')->count());
});
