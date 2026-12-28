<?php

use App\Modules\FamUnit\Domain\Models\AutonomousExitAgeRule;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-FAM-UNIT-005, REQ-PRL-004 (1.14c-a T1), REQ-PRL/datos.md §8.10.1 a §8.10.3, ADR-092 (c). CA-PRL-053 (tablas: RLS, tipos,
// índices, morph map, Auditable), CA-PRL-051 (auditoría de alta, retirada, y de alta, cambio y baja de regla), INV-001,
// INV-003, INV-004, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const AUTONOMOUS_EXIT_TABLES = ['autonomous_exit_authorizations', 'autonomous_exit_age_rules'];

const AUTONOMOUS_EXIT_KIND_MIGRATION = 'Modules/FamUnit/Database/migrations/2026_12_08_100100_add_autorizacion_salida_autonoma_to_terms_versions_kind_check.php';

/** Familia con el texto `autorizacion_salida_autonoma` publicado por la API. */
function autonomousExitFamily(string $slug): array
{
    $f = Fam::pickupFamily($slug, withText: false);
    $id = Fam::call($f['tenant'], $f['admin'], 'post', '/terms-versions', [
        'kind' => 'autorizacion_salida_autonoma',
        'title_translations' => ['es-ES' => 'Salida autónoma'],
        'body_translations' => ['es-ES' => 'Texto de prueba.'],
    ])->assertCreated()->json('public_id');
    Fam::call($f['tenant'], $f['admin'], 'post', "/terms-versions/{$id}/publish")->assertOk();

    return app(TenantContext::class)->runFor($f['tenant']->id, fn (): array => $f + [
        'link_id' => (int) DB::table('guardian_student_links')->where('public_id', $f['lp'])->value('id'),
        'terms_id' => (int) DB::table('terms_versions')->where('public_id', $id)->value('id'),
    ]);
}

function autonomousExitRow(array $f, array $overrides = []): array
{
    return $overrides + [
        'tenant_id' => $f['tenant']->id,
        'public_id' => (string) Str::ulid(),
        'student_person_id' => $f['student']->id,
        'guardian_student_link_id' => $f['link_id'],
        'terms_version_id' => $f['terms_id'],
        'channel' => 'presencial',
        'valid_from' => '2026-10-01',
        'valid_until' => null,
        'recorded_by' => $f['admin']->id,
        'created_at' => now(),
        'updated_at' => now(),
    ];
}

/** Intenta el `INSERT` en un savepoint y lo deshace; devuelve el mensaje del error o `null`. */
function autonomousExitTry(object $tenant, string $table, array $row): ?string
{
    return app(TenantContext::class)->runFor($tenant->id, function () use ($table, $row): ?string {
        DB::beginTransaction();

        try {
            DB::table($table)->insert($row);

            return null;
        } catch (QueryException $e) {
            return $e->getMessage();
        } finally {
            DB::rollBack();
        }
    });
}

test('CA-PRL-053 ADR-029 ADR-033 AR-16: las dos tablas tienen RLS ENABLE + FORCE, public_id char(26), text, date, timestamptz, sin academic_year_id y un índice completo por cada FK', function (): void {
    $owner = DB::connection('pgsql_owner');

    foreach (AUTONOMOUS_EXIT_TABLES as $table) {
        $rls = $owner->selectOne('SELECT relrowsecurity AS on, relforcerowsecurity AS forced FROM pg_class WHERE oid = ?::regclass', [$table]);
        $columns = collect($owner->select('SELECT attname AS name, format_type(atttypid, atttypmod) AS type FROM pg_attribute WHERE attrelid = ?::regclass AND attnum > 0 AND NOT attisdropped', [$table]))->pluck('type', 'name');

        expect($rls->on)->toBeTrue("{$table} sin RLS")
            ->and($rls->forced)->toBeTrue("{$table} sin FORCE RLS")
            ->and($columns['public_id'])->toBe('character(26)')
            ->and($columns->keys()->all())->toContain('tenant_id', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at')->not->toContain('academic_year_id');

        foreach ($columns as $type) {
            expect($type)->not->toStartWith('character varying')->not->toEndWith('without time zone');
        }

        $foreignKeys = $owner->select("SELECT conname, confdeltype, (SELECT string_agg(a.attname, ',' ORDER BY k.ord) FROM unnest(c.conkey) WITH ORDINALITY k(num, ord) JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.num) AS cols FROM pg_constraint c WHERE contype = 'f' AND conrelid = ?::regclass", [$table]);
        $indexes = collect($owner->select("SELECT indexdef FROM pg_indexes WHERE tablename = ? AND indexdef NOT LIKE '% WHERE %'", [$table]))->pluck('indexdef');

        foreach ($foreignKeys as $fk) {
            expect($fk->confdeltype)->toBe('a', "{$fk->conname}: la FK no es NO ACTION");

            // Las FK de autoría las pone `TenantMigration` sin índice (excepción de `AR-16`).
            if (! in_array($fk->cols, ['tenant_id', 'tenant_id,created_by', 'tenant_id,updated_by'], true)) {
                $needle = '('.str_replace(',', ', ', $fk->cols);
                expect($indexes->contains(fn (string $def): bool => str_contains($def, $needle)))->toBeTrue("{$table}: sin índice completo para {$fk->cols}");
            }
        }
    }
});

test('CA-PRL-053 RN-PRL-22 RN-PRL-23: los CHECK de la autorización y una sola vigente por alumno por índice', function (): void {
    $f = autonomousExitFamily('ae-check');
    $try = fn (array $o): ?string => autonomousExitTry($f['tenant'], 'autonomous_exit_authorizations', autonomousExitRow($f, $o));
    $withdrawn = ['withdrawn_at' => now(), 'withdrawn_by' => $f['admin']->id];

    expect($try([]))->toBeNull()
        ->and($try(['channel' => 'portal']))->toContain('autonomous_exit_authorizations_channel_check')
        ->and($try(['valid_until' => '2026-09-30']))->toContain('autonomous_exit_authorizations_valid_range_check')
        ->and($try(['withdrawn_at' => now()]))->toContain('autonomous_exit_authorizations_withdrawal_coherence_check')
        ->and($try(['withdrawal_notes' => 'sin retirada']))->toContain('autonomous_exit_authorizations_withdrawal_notes_check')
        ->and($try($withdrawn + ['withdrawal_notes' => str_repeat('a', 501)]))->toContain('autonomous_exit_authorizations_withdrawal_notes_check')
        ->and($try($withdrawn + ['withdrawal_notes' => str_repeat('a', 500)]))->toBeNull()
        ->and($try(['terms_version_id' => 999999999]))->toContain('autonomous_exit_auth_tenant_terms_foreign');

    app(TenantContext::class)->runFor($f['tenant']->id, function () use ($f, $withdrawn): void {
        DB::table('autonomous_exit_authorizations')->insert(autonomousExitRow($f, $withdrawn));
        DB::table('autonomous_exit_authorizations')->insert(autonomousExitRow($f));
    });

    expect($try([]))->toContain('autonomous_exit_authorizations_live_unique')
        ->and($try($withdrawn))->toBeNull();
});

test('CA-PRL-053 [P6] OPEN-PRL-06: las reglas de edad rechazan infantil y edades fuera de 1 a 18, y son únicas por etapa entre las vivas', function (): void {
    [$tenant] = provisionCoreTenant('ae-reglas');
    $row = fn (array $o = []): array => $o + ['tenant_id' => $tenant->id, 'public_id' => (string) Str::ulid(), 'stage' => 'primaria', 'min_age_years' => 10, 'created_at' => now(), 'updated_at' => now()];
    $try = fn (array $o): ?string => autonomousExitTry($tenant, 'autonomous_exit_age_rules', $row($o));

    foreach (AutonomousExitAgeRule::STAGES as $stage) {
        expect($try(['stage' => $stage]))->toBeNull();
    }

    expect($try(['stage' => 'infantil']))->toContain('autonomous_exit_age_rules_stage_check')
        ->and($try(['min_age_years' => 0]))->toContain('autonomous_exit_age_rules_min_age_check')
        ->and($try(['min_age_years' => 19]))->toContain('autonomous_exit_age_rules_min_age_check')
        ->and($try(['min_age_years' => 1]))->toBeNull()
        ->and($try(['min_age_years' => 18]))->toBeNull();

    app(TenantContext::class)->runFor($tenant->id, fn () => DB::table('autonomous_exit_age_rules')->insert($row()));
    expect($try([]))->toContain('autonomous_exit_age_rules_tenant_stage_unique')
        ->and($try(['deleted_at' => now()]))->toBeNull();
});

test('CA-PRL-053 CA-PRL-050 INV-001: la RLS oculta autorizaciones y reglas de otro centro y rechaza escribir con un tenant_id ajeno', function (): void {
    $a = autonomousExitFamily('ae-rls-a');
    [$b] = provisionCoreTenant('ae-rls-b');

    app(TenantContext::class)->runFor($a['tenant']->id, function () use ($a): void {
        DB::table('autonomous_exit_authorizations')->insert(autonomousExitRow($a));
        (new AutonomousExitAgeRule(['stage' => 'eso', 'min_age_years' => 12]))->save();
    });

    app(TenantContext::class)->runFor($b->id, function (): void {
        expect(DB::table('autonomous_exit_authorizations')->count())->toBe(0)
            ->and(DB::table('autonomous_exit_age_rules')->count())->toBe(0)
            ->and(AutonomousExitAuthorization::query()->count())->toBe(0)
            ->and(AutonomousExitAgeRule::query()->count())->toBe(0);
    });

    expect(autonomousExitTry($b, 'autonomous_exit_authorizations', autonomousExitRow($a)))->toContain('row-level security');
});

test('CA-PRL-051 CA-PRL-053 INV-003 RN-PRL-31: alta, cambio de vigencia y retirada, y alta, cambio y baja de regla, dejan una fila de auditoría cada una, sin motivo libre', function (): void {
    $f = autonomousExitFamily('ae-audit');

    app(TenantContext::class)->runFor($f['tenant']->id, function () use ($f): void {
        $authorization = new AutonomousExitAuthorization;
        $authorization->forceFill([
            'student_person_id' => $f['student']->id, 'guardian_student_link_id' => $f['link_id'], 'terms_version_id' => $f['terms_id'],
            'channel' => 'presencial', 'valid_from' => '2026-10-01', 'recorded_by' => $f['admin']->id,
        ])->save();
        $authorization->forceFill(['valid_until' => '2027-06-30'])->save();
        $authorization->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $f['admin']->id, 'withdrawal_notes' => 'motivo-libre-secreto'])->save();

        $rule = new AutonomousExitAgeRule(['stage' => 'primaria', 'min_age_years' => 10]);
        $rule->save();
        $rule->min_age_years = 11;
        $rule->save();
        $rule->delete();
    });

    expect(Relation::getMorphedModel('autonomous_exit_authorization'))->toBe(AutonomousExitAuthorization::class)
        ->and(Relation::getMorphedModel('autonomous_exit_age_rule'))->toBe(AutonomousExitAgeRule::class);

    foreach (['autonomous_exit_authorization' => ['created' => 1, 'updated' => 2], 'autonomous_exit_age_rule' => ['created' => 1, 'updated' => 1, 'deleted' => 1]] as $type => $events) {
        foreach ($events as $event => $count) {
            expect(Alum::auditCount($f['tenant'], $type, $event))->toBe($count, "{$type}.{$event}");
        }
    }

    $changes = json_encode(Alum::audit($f['tenant'], 'autonomous_exit_authorization'));

    expect($changes)->not->toContain('motivo-libre-secreto')->toContain('2027-06-30');
});

test('datos.md §8.10.3 ADR-092 (c): el CHECK de terms_versions.kind admite los cinco tipos y rechaza otros; la migración es reintentable y su down() se niega con filas del tipo nuevo', function (): void {
    [$tenant] = provisionCoreTenant('ae-kind');
    $row = fn (array $o = []): array => $o + [
        'tenant_id' => $tenant->id, 'public_id' => (string) Str::ulid(), 'kind' => 'autorizacion_salida_autonoma', 'version_number' => 90,
        'title_translations' => '{"es-ES":"t"}', 'body_translations' => '{"es-ES":"c"}', 'status' => 'borrador', 'requires_reacceptance' => false,
        'created_at' => now(), 'updated_at' => now(),
    ];

    expect(autonomousExitTry($tenant, 'terms_versions', $row()))->toBeNull()
        ->and(autonomousExitTry($tenant, 'terms_versions', $row(['kind' => 'autorizacion_recogida'])))->toBeNull()
        ->and(autonomousExitTry($tenant, 'terms_versions', $row(['kind' => 'otro'])))->toContain('terms_versions_kind_check')
        ->and(autonomousExitTry($tenant, 'terms_versions', $row(['requires_reacceptance' => true])))->toContain('terms_versions_reacceptance_kind_check');

    $owner = DB::connection('pgsql_owner');
    $platform = DB::connection('pgsql_platform');
    $state = fn (): object => $owner->selectOne("SELECT oid, convalidated AS v, pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = 'terms_versions_kind_check'");
    $migration = require app_path(AUTONOMOUS_EXIT_KIND_MIGRATION);

    $oid = $state()->oid;
    $migration->up();
    expect($state()->oid)->toBe($oid)->and($state()->v)->toBeTrue();

    $committed = $row(['version_number' => 91]);
    $platform->table('terms_versions')->insert($committed);

    try {
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'autorizacion_salida_autonoma');
    } finally {
        $platform->table('terms_versions')->where('public_id', $committed['public_id'])->delete();
    }

    try {
        $migration->down();
        expect($state()->def)->not->toContain('autorizacion_salida_autonoma')->toContain('autorizacion_recogida')->and($state()->v)->toBeTrue();
    } finally {
        $migration->up();
    }

    expect($state()->def)->toContain('autorizacion_salida_autonoma')->and($state()->v)->toBeTrue();
});

test('datos.md §8.10.1 §8.10.2: el down() de las tablas nuevas se niega mientras tengan filas', function (): void {
    [$tenant] = provisionCoreTenant('ae-down');
    $platform = DB::connection('pgsql_platform');
    $platform->table('autonomous_exit_age_rules')->insert(['tenant_id' => $tenant->id, 'public_id' => (string) Str::ulid(), 'stage' => 'eso', 'min_age_years' => 12, 'created_at' => now(), 'updated_at' => now()]);

    try {
        $migration = require app_path('Modules/FamUnit/Database/migrations/2026_12_08_100300_create_autonomous_exit_age_rules_table.php');
        expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'autonomous_exit_age_rules');
    } finally {
        $platform->table('autonomous_exit_age_rules')->where('tenant_id', $tenant->id)->delete();
    }
});

test('CA-PRL-053 RN-PRL-23 datos.md §8.10.1 (#857): el motor no deja borrar una autorización, ni tocar una retirada, ni cambiar de alumno, tutor o texto una vigente', function (): void {
    $f = autonomousExitFamily('ae-evidencia');

    // Todo en la transacción del test, con el rol de la aplicación; cada intento en un savepoint que se deshace.
    app(TenantContext::class)->runFor($f['tenant']->id, function () use ($f): void {
        $table = fn () => DB::table('autonomous_exit_authorizations');
        $table()->insert($row = autonomousExitRow($f));
        $attempt = function (Closure $write) use ($table, $row): ?string {
            DB::beginTransaction();

            try {
                $write($table()->where('public_id', $row['public_id']));

                return null;
            } catch (QueryException $e) {
                return (string) $e->errorInfo[0];
            } finally {
                DB::rollBack();
            }
        };

        expect($attempt(fn ($q) => $q->delete()))->toBe('42501');

        foreach (['student_person_id', 'guardian_student_link_id', 'terms_version_id', 'recorded_by'] as $column) {
            expect($attempt(fn ($q) => $q->update([$column => DB::raw("{$column} + 1")])))->toBe('23001', $column);
        }

        // La vigencia y la retirada de una autorización viva siguen permitidas.
        $withdraw = ['withdrawn_at' => now(), 'withdrawn_by' => $f['admin']->id];
        expect($attempt(fn ($q) => $q->update(['valid_until' => '2027-06-30'])))->toBeNull()
            ->and($attempt(fn ($q) => $q->update($withdraw)))->toBeNull();

        $table()->where('public_id', $row['public_id'])->update($withdraw);

        expect($attempt(fn ($q) => $q->update(['withdrawn_at' => null, 'withdrawn_by' => null])))->toBe('23001')
            ->and($attempt(fn ($q) => $q->update(['valid_until' => '2030-01-01'])))->toBe('23001');
    });

    foreach (['plataforma_app', 'plataforma_platform'] as $role) {
        expect((bool) DB::connection('pgsql_owner')->selectOne("SELECT has_table_privilege(?, 'autonomous_exit_authorizations', 'DELETE') AS ok", [$role])->ok)->toBeFalse($role);
    }
});
