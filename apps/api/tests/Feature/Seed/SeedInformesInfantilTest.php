<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

// REQ-SEED con REQ-INF-002 (1.18-c, funcional.md §13.4.5): bloque `informes_infantil`. RN-SEED-14, -22, INV-001, INV-003.

const SEED_REPORT_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado,familias,informes_infantil';

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('REQ-INF-002 RN-SEED-14 INV-003: el 0-3 del centro concertado queda con informes publicados, pendientes y en borrador, auditados', function (): void {
    Mail::fake();
    [$code, $output] = seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--profiles' => 'demo-concertado', '--blocks' => SEED_REPORT_BLOCKS, '--sync' => true]);

    // El verificador del bloque corre dentro del comando.
    expect($output)->not->toContain('informes_infantil.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    expect(DB::table('jobs')->count())->toBe(0);

    $platform = DB::connection('pgsql_platform');
    $tenant = $platform->table('tenants')->where('slug', 'demo-concertado')->first();
    $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);

    foreach (['publicado', 'pendiente_validacion', 'borrador'] as $status) {
        expect($of('infant_development_reports')->where('status', $status)->count())->toBeGreaterThan(0, $status);
    }

    expect($of('audit_logs')->where('auditable_type', 'infant_development_report')->where('event', 'created')->where('actor_type', 'console')->count())
        ->toBe($of('infant_development_reports')->count());
});
