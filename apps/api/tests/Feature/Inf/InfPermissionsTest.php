<?php

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

// REQ-INF-001 (1.18-a1), permisos.md §2, §4, CA-INF-001, CA-INF-073, RPERM-011, INV-002, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const INF_CODES = ['ciclo_infantil.actualizar', 'ciclo_infantil.aprobar', 'ciclo_infantil.leer'];

/** @return list<string> `código:ámbito` de `inf` de un rol del centro en curso */
function infGrantsOf(string $roleCode): array
{
    $role = Role::where('code', $roleCode)->firstOrFail();

    return PermissionRole::where('role_id', $role->id)->whereIn('permission_code', INF_CODES)->get()
        ->map(static fn (PermissionRole $p): string => "{$p->permission_code}:{$p->scope}")->sort()->values()->all();
}

/** La siembra exacta de `permisos.md §4` para `1.18-a1` y `-a2`: `docente` y `tutor_grupo`, nada (CA-INF-073). */
function expectInfSeed(): void
{
    $all = ['ciclo_infantil.actualizar:todos', 'ciclo_infantil.aprobar:todos', 'ciclo_infantil.leer:todos'];

    expect(infGrantsOf('administrador_centro'))->toBe($all)
        ->and(infGrantsOf('direccion'))->toBe($all)
        ->and(infGrantsOf('secretaria'))->toBe(['ciclo_infantil.leer:todos']);

    foreach (Role::where('is_system', true)->whereNotIn('code', ['administrador_centro', 'direccion', 'secretaria'])->pluck('code') as $code) {
        expect(infGrantsOf($code))->toBe([], $code);
    }
}

test('CA-INF-001: tras platform:sync-registry existen el módulo inf y sus permisos, con ámbitos explícitos y sin categoría especial', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();

    $rows = Permission::query()->where('module_code', 'inf')->orderBy('code')->get();

    expect(DB::table('modules')->where('code', 'inf')->exists())->toBeTrue()
        ->and($rows->pluck('code')->all())->toBe(INF_CODES)
        ->and($rows->pluck('applicable_scopes')->all())->toBe([['todos'], ['todos'], ['todos']])
        ->and($rows->contains(fn (Permission $p): bool => $p->is_special_category))->toBeFalse();
});

test('CA-INF-073 RPERM-011: el alta de un centro siembra exactamente las concesiones de permisos.md §4', function (): void {
    [$tenant] = provisionCoreTenant('inf-seed');

    app(TenantContext::class)->runFor($tenant->id, fn () => expectInfSeed());
});

test('REQ-INF-001 permisos.md §4: inf:grant-permissions repone la siembra, es idempotente y no toca un rol personalizado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('inf-cmd');
    $run = fn (Closure $fn): mixed => app(TenantContext::class)->runFor($tenant->id, $fn);
    $count = fn (): int => $run(fn (): int => PermissionRole::query()->whereIn('permission_code', INF_CODES)->count());

    $seeded = $count();
    $custom = $run(fn (): int => (int) Role::forceCreate(['tenant_id' => $tenant->id, 'code' => 'rol_propio', 'name' => 'Rol propio', 'is_system' => false])->id);
    $run(fn () => PermissionRole::query()->whereIn('permission_code', INF_CODES)->get()->each->forceDelete());

    test()->artisan('inf:grant-permissions')->assertSuccessful();
    test()->artisan('inf:grant-permissions')->assertSuccessful();

    expect($count())->toBe($seeded)
        ->and($run(fn (): int => PermissionRole::query()->where('role_id', $custom)->count()))->toBe(0);
    $run(fn () => expectInfSeed());
});

test('issue #387: inf:grant-permissions no concede nada y falla si algún permiso está retirado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('inf-cmd-ret');
    $run = fn (Closure $fn): mixed => app(TenantContext::class)->runFor($tenant->id, $fn);
    $run(fn () => PermissionRole::query()->whereIn('permission_code', INF_CODES)->get()->each->delete());
    $owner = DB::connection('pgsql_owner');
    $owner->table('permissions')->where('code', 'ciclo_infantil.leer')->update(['retired_at' => now()]);

    try {
        test()->artisan('inf:grant-permissions')->expectsOutputToContain('ciclo_infantil.leer')->assertFailed();

        expect($run(fn (): int => PermissionRole::query()->whereIn('permission_code', INF_CODES)->count()))->toBe(0);
    } finally {
        $owner->table('permissions')->where('code', 'ciclo_infantil.leer')->update(['retired_at' => null]);
    }
});

test('#980 REQ-INF-001 INV-002: inf:grant-permissions no repone una concesión que el centro revocó', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('inf-cmd-980');
    $run = fn (Closure $fn): mixed => app(TenantContext::class)->runFor($tenant->id, $fn);
    $count = fn (): int => $run(fn (): int => PermissionRole::query()->whereIn('permission_code', INF_CODES)->count());

    $seeded = $count();
    $run(fn () => PermissionRole::query()->whereIn('permission_code', INF_CODES)->firstOrFail()->delete());

    test()->artisan('inf:grant-permissions')->assertSuccessful();

    expect($count())->toBe($seeded - 1);
});
