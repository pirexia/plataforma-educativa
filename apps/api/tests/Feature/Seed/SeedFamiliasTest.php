<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\FamilyPlan;
use Tests\Support\Seed\FamilyTexts;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED 1.15b-b T3: bloque `familias`. La generación completa es cara: un solo test la hace una vez.
 */

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('CA-SEED-012 RN-SEED-22 RN-SEED-29: el plan de familias es determinista y tiene todas las formas, hermanos, restricción judicial y los tres estados', function (): void {
    foreach (DemoProfile::cases() as $profile) {
        foreach ([300, 757, 1200] as $count) {
            $units = FamilyPlan::units($profile, $count, 5);
            $students = array_merge(...array_column($units, 'students'));
            sort($students);
            $numbers = array_merge(...array_map(fn (array $u): array => array_column($u['guardians'], 'number'), $units));
            $restricted = array_filter($units, fn (array $u): bool => $u['revoked'] !== null);

            expect($units)->toBe(FamilyPlan::units($profile, $count, 5))
                ->and($students)->toBe(range(0, $count - 1))
                ->and($numbers)->toBe(range(1, count($numbers)))
                ->and(array_column($units, 'kind'))->toContain('biparental', 'monoparental', 'compartida')
                ->and(array_filter($units, fn (array $u): bool => count($u['students']) > 1))->not->toBe([])
                ->and(array_filter($units, fn (array $u): bool => $u['pickup']))->not->toBe([])
                ->and($restricted)->not->toBe([]);

            foreach ($restricted as $unit) {
                expect($unit['guardians'])->toHaveCount(2)->and($unit['guardians'][$unit['revoked']]['active'])->toBeTrue()->and($unit['pickup'])->toBeFalse();
            }

            $states = [];

            foreach (array_slice($units, 0, 3) as $unit) {
                foreach ($unit['consents'][$unit['students'][0]] as $level => $state) {
                    $states["{$level}.{$state}"] = true;
                }
            }

            expect($states)->toHaveCount(6);
        }
    }
});

test('CA-SEED-012 CA-SEED-014 CA-SEED-016 CA-SEED-017 CA-SEED-018 CA-SEED-025 CA-SEED-031 INV-001 INV-003 RN-SEED-20: la generación completa deja las familias, sus consentimientos y la restricción judicial', function (): void {
    Mail::fake();
    $started = microtime(true);
    [$code, $output] = seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--volume' => 'reduced', '--sync' => true]);
    fwrite(STDERR, sprintf("\n[seed] generación completa de los tres centros: %.1f s\n", microtime(true) - $started));

    // El verificador (`CA-SEED-012`: los tres estados en los dos niveles, `CA-SEED-017`) corre dentro del comando.
    expect($output)->not->toContain('familias.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect(DB::table('jobs')->count())->toBe(0);

    $platform = DB::connection('pgsql_platform');
    $tenants = $platform->table('tenants')->orderBy('slug')->get();
    $units = [];

    foreach ($tenants as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);
        $students = (int) $platform->table('seed_run_tenants')->where('affected_tenant_id', $tenant->id)->value('student_count');
        $block = $platform->table('seed_run_blocks')->where('tenant_id', $tenant->id)->where('block_code', 'familias')->first();
        fwrite(STDERR, "\n[seed] {$tenant->slug}: {$students} alumnos, {$block->row_counts}\n");

        // `CA-SEED-025`: la marca de sintético alcanza a todo el centro. `RN-SEED-20`: ni teléfonos ni fotografías.
        expect($tenant->is_synthetic)->toBeTrue()->and($block->status)->toBe('completado')
            ->and($of('family_unit_students')->count())->toBe($students)
            ->and($of('people')->whereNotNull('contact_phone')->count())->toBe(0)
            ->and($of('pickup_photos')->count())->toBe(0)
            ->and($of('autonomous_exit_authorizations')->count())->toBe(0)
            ->and($of('pickup_authorizations')->count())->toBeGreaterThan(0);

        // `CA-SEED-016`: el tutor revocado por resolución judicial conserva su cuenta activa y su rol.
        $revoked = $of('guardian_student_links')->where('guardian_student_links.status', 'revocado')
            ->join('guardians as g', 'g.id', '=', 'guardian_student_links.guardian_id')
            ->join('users as u', 'u.person_id', '=', 'g.person_id')
            ->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->get(['guardian_student_links.revocation_reason', 'u.status', 'u.email', 'r.code']);

        expect($revoked)->not->toBeEmpty();

        foreach ($revoked as $row) {
            expect($row->revocation_reason)->toBe('resolucion_judicial')->and($row->status)->toBe('activo')->and($row->code)->toBe('tutor_legal')
                ->and($row->email)->toMatch("/^tutor[0-9]+\.{$tenant->slug}@example\.com$/");
        }

        // Parte de los tutores tiene cuenta activa; el resto, pendiente y sin rol.
        $accounts = $of('guardians')->join('users as u', 'u.person_id', '=', 'guardians.person_id')
            ->leftJoin('role_user as ru', 'ru.user_id', '=', 'u.id')->get(['u.status', 'ru.role_id']);
        expect($accounts->where('status', 'activo')->count())->toBeGreaterThan(0)
            ->and($accounts->where('status', 'pendiente')->count())->toBeGreaterThan(0)
            ->and($accounts->where('status', 'pendiente')->whereNotNull('role_id')->count())->toBe(0);

        // Los textos de demostración llevan el marcador en los cuatro idiomas.
        foreach ($of('terms_versions')->where('status', 'publicada')->get() as $version) {
            $titles = json_decode($version->title_translations, true);

            foreach (FamilyTexts::MARKERS as $locale => $marker) {
                expect($titles[$locale])->toStartWith($marker);
            }
        }

        expect($of('terms_versions')->where('status', 'publicada')->count())->toBe(3);

        // `CA-SEED-018`.
        expect($of('people')->whereNotNull('locale')->distinct()->pluck('locale')->sort()->values()->all())->toBe(['de', 'en', 'es-ES', 'fr']);

        // `CA-SEED-034`: cada alta deja su `created` con actor de consola.
        foreach (['family_units' => 'family_unit', 'guardians' => 'guardian', 'guardian_student_links' => 'guardian_student_link'] as $table => $alias) {
            expect($of('audit_logs')->where('auditable_type', $alias)->where('event', 'created')->where('actor_type', 'console')->count())
                ->toBe($of($table)->count());
        }

        $units[$tenant->id] = $of('family_units')->value('public_id');
    }

    // `CA-SEED-031` (`INV-001`): desde un centro, la unidad de otro no existe.
    foreach ($units as $tenantId => $publicId) {
        foreach ($units as $otherId => $other) {
            $visible = app(TenantContext::class)->runFor($tenantId, fn (): int => DB::table('family_units')->where('public_id', $other)->count());

            expect($visible)->toBe($tenantId === $otherId ? 1 : 0);
        }
    }

    // `RN-SEED-23`: la misma semilla vuelve a dar la misma huella.
    $fingerprint = fn (): ?string => $platform->table('seed_run_blocks as b')->join('tenants as t', 't.id', '=', 'b.tenant_id')
        ->where('t.slug', 'demo-publico')->where('b.block_code', 'familias')->value('b.block_fingerprint');
    $first = $fingerprint();
    seedReset(0);

    expect(seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--profiles' => 'demo-publico', '--sync' => true])[0])->toBe(0)
        ->and($fingerprint())->toBe($first)->and($first)->not->toBeNull();
});
