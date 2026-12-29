<?php

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

// REQ-CALIF-001 (1.16-a T2), permisos.md §2, §4, CA-CALIF-025, RPERM-011, INV-002, INV-015: catálogo, siembra por
// `tenant:provision-defaults` y `calif:grant-permissions`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const CALIF_CODES = ['boletin.crear', 'boletin.firmar', 'boletin.leer', 'calificacion.actualizar', 'calificacion.leer', 'configuracion_evaluacion.actualizar', 'configuracion_evaluacion.crear', 'configuracion_evaluacion.eliminar', 'configuracion_evaluacion.leer', 'evaluacion.aprobar', 'evaluacion.crear', 'evaluacion.leer', 'evaluacion.publicar', 'evaluacion_competencias.actualizar', 'evaluacion_competencias.leer'];

/** @return list<string> `código:ámbito` de `calif` de un rol del centro en curso */
function califGrantsOf(string $roleCode): array
{
    $role = Role::where('code', $roleCode)->firstOrFail();

    return PermissionRole::where('role_id', $role->id)->whereIn('permission_code', CALIF_CODES)->get()
        ->map(static fn (PermissionRole $p): string => "{$p->permission_code}:{$p->scope}")->sort()->values()->all();
}

/** Comprueba la siembra exacta de `permisos.md §4` para `1.16-a`, `1.16-b` y `1.17-a`. */
function expectCalifSeed(): void
{
    $all = array_map(static fn (string $c): string => "{$c}:todos", CALIF_CODES);
    $config = ['configuracion_evaluacion.actualizar:todos', 'configuracion_evaluacion.crear:todos', 'configuracion_evaluacion.eliminar:todos', 'configuracion_evaluacion.leer:todos'];

    expect(califGrantsOf('administrador_centro'))->toBe($all)
        ->and(califGrantsOf('direccion'))->toBe(['boletin.crear:todos', 'boletin.leer:todos', 'calificacion.leer:todos', ...$config, 'evaluacion.aprobar:todos', 'evaluacion.crear:todos', 'evaluacion.leer:todos', 'evaluacion.publicar:todos', 'evaluacion_competencias.leer:todos'])
        ->and(califGrantsOf('secretaria'))->toBe(['boletin.leer:todos', 'calificacion.leer:todos', 'configuracion_evaluacion.leer:todos', 'evaluacion.leer:todos', 'evaluacion_competencias.leer:todos'])
        ->and(califGrantsOf('docente'))->toBe(['calificacion.actualizar:clase', 'calificacion.leer:clase', 'configuracion_evaluacion.leer:todos', 'evaluacion.leer:clase'])
        ->and(califGrantsOf('tutor_grupo'))->toBe(['boletin.crear:grupo', 'boletin.firmar:grupo', 'boletin.leer:grupo', 'calificacion.leer:grupo', 'evaluacion.aprobar:grupo', 'evaluacion.leer:grupo', 'evaluacion_competencias.actualizar:grupo', 'evaluacion_competencias.leer:grupo'])
        ->and(califGrantsOf('tutor_legal'))->toBe(['boletin.leer:unidad_familiar', 'calificacion.leer:unidad_familiar', 'evaluacion_competencias.leer:unidad_familiar']);

    foreach (Role::where('is_system', true)->whereNotIn('code', ['administrador_centro', 'direccion', 'secretaria', 'docente', 'tutor_grupo', 'tutor_legal'])->pluck('code') as $code) {
        expect(califGrantsOf($code))->toBe([], $code);
    }
}

test('CA-CALIF-025 permisos.md §2: tras platform:sync-registry el catálogo de calif es el de 1.16-a, 1.16-b, 1.17-a y 1.17-b1, sin categoría especial', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();

    $rows = Permission::query()->where('module_code', 'calif')->orderBy('code')->get()->keyBy('code');

    expect($rows->keys()->sort()->values()->all())->toBe(CALIF_CODES)
        ->and($rows['calificacion.leer']->applicable_scopes)->toBe(['todos', 'grupo', 'clase', 'unidad_familiar'])
        ->and($rows['evaluacion.aprobar']->applicable_scopes)->toBe(['todos', 'grupo'])
        ->and($rows['evaluacion.publicar']->applicable_scopes)->toBe(['todos'])
        ->and($rows['boletin.leer']->applicable_scopes)->toBe(['todos', 'grupo', 'unidad_familiar'])
        ->and($rows['boletin.crear']->applicable_scopes)->toBe(['todos', 'grupo'])
        ->and($rows['boletin.firmar']->applicable_scopes)->toBe(['todos', 'grupo'])
        ->and($rows->contains(fn (Permission $p): bool => $p->is_special_category))->toBeFalse();
});

test('CA-CALIF-025 RPERM-011: el alta de un centro siembra exactamente las concesiones de permisos.md §4', function (): void {
    [$tenant] = provisionCoreTenant('calif-seed');

    app(TenantContext::class)->runFor($tenant->id, fn () => expectCalifSeed());
});

test('CA-CALIF-025: calif:grant-permissions repone la siembra, es idempotente y no toca un rol personalizado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('calif-cmd');
    $run = fn (Closure $fn): mixed => app(TenantContext::class)->runFor($tenant->id, $fn);
    $count = fn (): int => $run(fn (): int => PermissionRole::query()->whereIn('permission_code', CALIF_CODES)->count());

    $seeded = $count();
    $custom = $run(fn (): int => (int) Role::forceCreate(['tenant_id' => $tenant->id, 'code' => 'rol_propio', 'name' => 'Rol propio', 'is_system' => false])->id);
    $run(fn () => PermissionRole::query()->whereIn('permission_code', CALIF_CODES)->get()->each->forceDelete());

    test()->artisan('calif:grant-permissions')->assertSuccessful();
    test()->artisan('calif:grant-permissions')->assertSuccessful();

    expect($count())->toBe($seeded)
        ->and($run(fn (): int => PermissionRole::query()->where('role_id', $custom)->count()))->toBe(0);
    $run(fn () => expectCalifSeed());
});

test('issue #387: calif:grant-permissions no concede nada y falla si algún permiso está retirado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('calif-cmd-ret');
    $run = fn (Closure $fn): mixed => app(TenantContext::class)->runFor($tenant->id, $fn);
    $run(fn () => PermissionRole::query()->whereIn('permission_code', CALIF_CODES)->get()->each->forceDelete());
    $owner = DB::connection('pgsql_owner');
    $owner->table('permissions')->where('code', 'calificacion.leer')->update(['retired_at' => now()]);

    try {
        test()->artisan('calif:grant-permissions')->expectsOutputToContain('calificacion.leer')->assertFailed();

        expect($run(fn (): int => PermissionRole::query()->whereIn('permission_code', CALIF_CODES)->count()))->toBe(0);
    } finally {
        $owner->table('permissions')->where('code', 'calificacion.leer')->update(['retired_at' => null]);
    }
});
