<?php

use App\Modules\Auth\Infrastructure\Jobs\PurgeLoginAttempts;
use App\Modules\Auth\Infrastructure\Jobs\PurgeSamlAuthRequests;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// #457, ADR-100 (REQ-AUTH-001, INV-001): el worker purga sin las credenciales del propietario.
// Las filas se confirman por `pgsql_platform` porque `pgsql_purge` es otra conexión y no ve la
// transacción del test.

function insertAttempt(int $tenantId, DateTimeInterface $at): int
{
    return DB::connection('pgsql_platform')->table('login_attempts')->insertGetId([
        'tenant_id' => $tenantId,
        'email' => 'purga@example.com',
        'outcome' => 'credenciales_invalidas',
        'attempted_at' => $at,
    ]);
}

afterEach(function (): void {
    foreach (DB::connection('pgsql_platform')->table('login_attempts')->distinct()->pluck('tenant_id') as $tenantId) {
        DB::connection('pgsql_owner')->transaction(function () use ($tenantId): void {
            DB::connection('pgsql_owner')->select("SELECT set_config('app.tenant_id', ?, true)", [(string) $tenantId]);
            DB::connection('pgsql_owner')->delete('DELETE FROM login_attempts WHERE tenant_id = ?', [$tenantId]);
        });
    }
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

test('#457: PurgeLoginAttempts borra por pgsql_purge solo lo vencido y solo de su centro', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $old = insertAttempt($a->id, now()->subDays(400));
    $recent = insertAttempt($a->id, now()->subDay());
    $oldOfB = insertAttempt($b->id, now()->subDays(400));

    app(TenantContext::class)->runFor($a->id, function () use ($a): void {
        PurgeLoginAttempts::dispatch($a->id);
    });

    $left = DB::connection('pgsql_platform')->table('login_attempts')->pluck('id')->all();

    expect(DB::connection('pgsql_purge')->selectOne('SELECT current_user AS u')->u)->toBe('plataforma_purge')
        ->and($left)->not->toContain($old)->toContain($recent)->toContain($oldOfB);
});

test('#457: las purgas SAML corren con el rol de la aplicación', function (): void {
    $tenant = Tenant::factory()->create();
    DB::flushQueryLog();
    DB::enableQueryLog();

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        PurgeSamlAuthRequests::dispatch($tenant->id);
    });

    $deletes = array_filter(DB::connection('pgsql')->getQueryLog(), fn (array $q) => str_starts_with($q['query'], 'delete from "saml_auth_requests"'));
    DB::disableQueryLog();

    expect($deletes)->not->toBeEmpty();
});

test('#457: plataforma_purge no tiene BYPASSRLS ni más privilegios que SELECT y DELETE sobre login_attempts', function (): void {
    $role = DB::connection('pgsql_owner')->selectOne("SELECT rolbypassrls, rolsuper, rolcreaterole, rolcreatedb FROM pg_roles WHERE rolname = 'plataforma_purge'");
    $grants = DB::connection('pgsql_owner')->select(<<<'SQL'
        SELECT c.relname, p.privilege_type
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = 'public'
        CROSS JOIN LATERAL aclexplode(c.relacl) p
        WHERE p.grantee = (SELECT oid FROM pg_roles WHERE rolname = 'plataforma_purge')
        ORDER BY 1, 2
        SQL);

    expect([$role->rolbypassrls, $role->rolsuper, $role->rolcreaterole, $role->rolcreatedb])->toBe([false, false, false, false])
        ->and(array_map(fn ($g) => "{$g->relname}:{$g->privilege_type}", $grants))->toBe(['login_attempts:DELETE', 'login_attempts:SELECT']);
});

test('INV-003: reaplicar 01-tenancy.sql.tpl no devuelve UPDATE ni DELETE a las tablas de solo anexar', function (): void {
    preg_match('/^DO \$\$.*?^\$\$;/ms', (string) file_get_contents(base_path('../../infra/containers/postgres/init/01-tenancy.sql.tpl')), $block);
    $owner = DB::connection('pgsql_owner');
    $owner->beginTransaction();

    try {
        $owner->unprepared($block[0]);
        $row = $owner->selectOne(<<<'SQL'
            SELECT has_table_privilege('plataforma_app', 'login_attempts', 'DELETE') AS app_delete,
                   has_table_privilege('plataforma_platform', 'audit_logs', 'UPDATE') AS platform_update
            SQL);
    } finally {
        $owner->rollBack();
    }

    expect($row->app_delete)->toBeFalse()->and($row->platform_update)->toBeFalse();
})->skip(fn () => ! is_file(base_path('../../infra/containers/postgres/init/01-tenancy.sql.tpl')), 'La raíz del repositorio no está montada; CI sí la tiene.');
