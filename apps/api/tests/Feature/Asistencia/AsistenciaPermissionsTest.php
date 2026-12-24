<?php

use App\Models\Module;
use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use App\Modules\Asistencia\Infrastructure\AsistenciaServiceProvider;
use App\Modules\Core\Application\ProvisionTenantDefaults;
use App\Modules\Core\Domain\ModuleCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadTimetableHelpers as Tt;

// REQ-ACAD-003 (1.13-a2 T1), asistencia.md §7.1 §7.3 §8.1, CA-ACAD-174 (catálogo y siembra de roles; conceder un ámbito no admitido
// ⇒ 422; ningún rol docente con `todos`), RN-ACAD-183 (ADR-063 §5.4), OPEN-ACAD-51, RPERM-011, INV-002, INV-015. Catálogo y
// descriptor materializados por `platform:sync-registry`; siembra por `tenant:provision-defaults` y por `asistencia:grant-permissions`.
// `1.13-b` T1 (CA-ACAD-189 por analogía con CA-ACAD-174): `asistencia.aprobar`, `configuracion_asistencia.*` y el ámbito
// `unidad_familiar` de `asistencia.leer`; `fam_unit` entra en `depends_on` (§8.1).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const ASISTENCIA_CODES = ['asistencia.actualizar', 'asistencia.aprobar', 'asistencia.crear', 'asistencia.eliminar', 'asistencia.leer', 'configuracion_asistencia.actualizar', 'configuracion_asistencia.leer'];

/** Cuenta las concesiones de asistencia del centro en curso. */
function asistenciaGrantCount(): int
{
    return PermissionRole::query()->where(fn ($q) => $q->where('permission_code', 'like', 'asistencia.%')->orWhere('permission_code', 'like', 'configuracion_asistencia.%'))->count();
}

/** @return list<string> permisos de asistencia de un rol, ordenados, con su ámbito (`código:ámbito`) */
function asistenciaGrantsOf(string $roleCode): array
{
    $role = Role::where('code', $roleCode)->firstOrFail();

    return PermissionRole::where('role_id', $role->id)->where(fn ($q) => $q->where('permission_code', 'like', 'asistencia.%')->orWhere('permission_code', 'like', 'configuracion_asistencia.%'))->get()
        ->map(static fn (PermissionRole $p): string => "{$p->permission_code}:{$p->scope}")->sort()->values()->all();
}

function asistenciaRevokeAll(object $tenant): void
{
    app(TenantContext::class)->runFor($tenant->id, function (): void {
        PermissionRole::query()->where(fn ($q) => $q->where('permission_code', 'like', 'asistencia.%')->orWhere('permission_code', 'like', 'configuracion_asistencia.%'))->get()->each->forceDelete();
    });
}

test('CA-ACAD-174 asistencia.md §7.1: tras platform:sync-registry, permissions contiene exactamente los siete códigos de las entregas a y b con sus ámbitos admitidos, sin categoría especial ni exportar/importar', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();

    $rows = Permission::query()->where('module_code', 'asistencia')->orderBy('code')->get()->keyBy('code');

    expect($rows->keys()->all())->toBe(ASISTENCIA_CODES)
        ->and($rows['asistencia.leer']->applicable_scopes)->toBe(['todos', 'grupo', 'clase', 'unidad_familiar'])
        ->and($rows['asistencia.crear']->applicable_scopes)->toBe(['todos', 'grupo', 'clase'])
        ->and($rows['asistencia.actualizar']->applicable_scopes)->toBe(['todos', 'grupo', 'clase'])
        ->and($rows['asistencia.eliminar']->applicable_scopes)->toBe(['todos', 'grupo'])
        ->and($rows['asistencia.aprobar']->applicable_scopes)->toBe(['todos', 'grupo'])
        ->and($rows['configuracion_asistencia.leer']->applicable_scopes)->toBe(['todos'])
        ->and($rows['configuracion_asistencia.actualizar']->applicable_scopes)->toBe(['todos']);

    foreach ($rows as $permission) {
        expect($permission->is_special_category)->toBeFalse()
            ->and($permission->retired_at)->toBeNull()
            ->and($permission->resource)->toBe(str_starts_with($permission->code, 'configuracion_asistencia.') ? 'configuracion_asistencia' : 'asistencia');
    }

    expect(Permission::query()->whereIn('code', ['asistencia.exportar', 'asistencia.importar', 'configuracion_asistencia.crear', 'configuracion_asistencia.eliminar'])->count())->toBe(0);
});

test('OPEN-ACAD-45 asistencia.md §8.1 ADR-045: el descriptor es fase 1, no esencial y depende de curso, acad, alum y fam_unit (1.13-b)', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();

    $descriptor = (new AsistenciaServiceProvider(app()))->moduleDescriptor();

    expect(array_column($descriptor['notification_types'], 'code'))->toBe(['asistencia.faltas_sin_justificar']);
    unset($descriptor['notification_types']);

    expect($descriptor)->toBe(['code' => 'asistencia', 'name_key' => 'modules.asistencia', 'phase' => '1', 'depends_on' => ['curso', 'acad', 'alum', 'fam_unit'], 'essential' => false])
        ->and(Module::query()->findOrFail('asistencia')->retired_at)->toBeNull();

    $catalogued = app(ModuleCatalog::class)->find('asistencia');

    expect($catalogued)->not->toBeNull()
        ->and($catalogued->dependsOn)->toBe(['curso', 'acad', 'alum', 'fam_unit'])
        ->and($catalogued->essential)->toBeFalse();
});

test('CA-ACAD-174 AR-12 INV-009: el nombre del módulo y la etiqueta del recurso existen en es, en, de y fr, y cada permiso declara su resource_label_key', function (): void {
    foreach (['es', 'en', 'de', 'fr'] as $locale) {
        foreach (['modules.asistencia', 'asistencia.permissions.resources.asistencia', 'asistencia.permissions.resources.configuracion_asistencia', 'acad.dependents.attendance_rolls'] as $key) {
            expect(trans($key, [], $locale))->not->toBe($key, "{$key} sin traducir en {$locale}")->and(trans($key, [], $locale))->not->toBe('');
        }
    }

    $declared = (new AsistenciaServiceProvider(app()))->declaredPermissions();

    expect($declared)->toHaveCount(7);

    foreach ($declared as $permission) {
        expect($permission['resource_label_key'])->toBe("asistencia.permissions.resources.{$permission['resource']}");
    }
});

test('CA-ACAD-174 OPEN-ACAD-51 asistencia.md §7.3 RN-ACAD-183: tenant:provision-defaults siembra exactamente las concesiones de las entregas a y b; ningún rol docente recibe todos y el resto de roles, nada', function (): void {
    [$tenant] = provisionCoreTenant('asist-seed');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        // `asistencia.md §7.3`: administrador y dirección, todo con `todos`; secretaría, leer y aprobar (justificar).
        $all = ['asistencia.actualizar:todos', 'asistencia.aprobar:todos', 'asistencia.crear:todos', 'asistencia.eliminar:todos', 'asistencia.leer:todos', 'configuracion_asistencia.actualizar:todos', 'configuracion_asistencia.leer:todos'];

        expect(asistenciaGrantsOf('administrador_centro'))->toBe($all)
            ->and(asistenciaGrantsOf('direccion'))->toBe($all)
            ->and(asistenciaGrantsOf('secretaria'))->toBe(['asistencia.aprobar:todos', 'asistencia.leer:todos'])
            ->and(asistenciaGrantsOf('orientador'))->toBe(['asistencia.leer:todos'])
            ->and(asistenciaGrantsOf('docente'))->toBe(['asistencia.actualizar:clase', 'asistencia.crear:clase', 'asistencia.leer:clase'])
            ->and(asistenciaGrantsOf('tutor_grupo'))->toBe(['asistencia.actualizar:grupo', 'asistencia.aprobar:grupo', 'asistencia.crear:grupo', 'asistencia.eliminar:grupo', 'asistencia.leer:grupo'])
            ->and(asistenciaGrantsOf('tutor_legal'))->toBe(['asistencia.leer:unidad_familiar']);

        $others = Role::where('is_system', true)
            ->whereNotIn('code', ['administrador_centro', 'direccion', 'secretaria', 'orientador', 'docente', 'tutor_grupo', 'tutor_legal'])
            ->pluck('code');

        expect($others)->not->toBeEmpty();

        foreach ($others as $code) {
            expect(asistenciaGrantsOf($code))->toBe([], $code);
        }
    });

    // Ningún rol docente recibe `todos` (`ADR-063 §5.4`): ni `docente` ni `tutor_grupo` están en la lista de `todos`.
    expect(array_keys(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_GRANTS))->toBe(['administrador_centro', 'direccion', 'secretaria', 'orientador'])
        ->and(array_keys(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_GRUPO_GRANTS))->toBe(['tutor_grupo'])
        ->and(array_keys(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_CLASE_GRANTS))->toBe(['docente'])
        ->and(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_CLASE_GRANTS['docente'])->not->toContain('asistencia.eliminar')->not->toContain('asistencia.aprobar')
        ->and(array_keys(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_UNIDAD_FAMILIAR_GRANTS))->toBe(['tutor_legal'])
        ->and(ProvisionTenantDefaults::ASISTENCIA_PERMISSION_UNIDAD_FAMILIAR_GRANTS['tutor_legal'])->toBe(['asistencia.leer']);
});

test('CA-ACAD-174 asistencia.md §7.3: asistencia:grant-permissions repone la siembra en un centro existente, es idempotente y no toca un rol personalizado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('asist-cmd');

    $seeded = app(TenantContext::class)->runFor($tenant->id, fn (): int => asistenciaGrantCount());
    expect($seeded)->toBe(7 + 7 + 2 + 1 + 3 + 5 + 1);

    $custom = app(TenantContext::class)->runFor($tenant->id, fn (): int => (int) Role::forceCreate([
        'tenant_id' => $tenant->id, 'code' => 'rol_propio', 'name' => 'Rol propio', 'is_system' => false,
    ])->id);

    asistenciaRevokeAll($tenant);
    expect(app(TenantContext::class)->runFor($tenant->id, fn (): int => asistenciaGrantCount()))->toBe(0);

    test()->artisan('asistencia:grant-permissions')->assertSuccessful();
    $afterFirst = app(TenantContext::class)->runFor($tenant->id, fn (): int => asistenciaGrantCount());

    test()->artisan('asistencia:grant-permissions')->assertSuccessful();
    $afterSecond = app(TenantContext::class)->runFor($tenant->id, fn (): int => asistenciaGrantCount());

    expect($afterFirst)->toBe($seeded)->and($afterSecond)->toBe($seeded);

    app(TenantContext::class)->runFor($tenant->id, function () use ($custom): void {
        expect(PermissionRole::query()->where('role_id', $custom)->count())->toBe(0)
            ->and(asistenciaGrantsOf('docente'))->toBe(['asistencia.actualizar:clase', 'asistencia.crear:clase', 'asistencia.leer:clase'])
            ->and(asistenciaGrantsOf('tutor_grupo'))->toContain('asistencia.leer:grupo', 'asistencia.aprobar:grupo')
            ->and(asistenciaGrantsOf('tutor_legal'))->toBe(['asistencia.leer:unidad_familiar'])
            ->and(asistenciaGrantsOf('secretaria'))->toBe(['asistencia.aprobar:todos', 'asistencia.leer:todos']);
    });
});

test('issue #387 asistencia.md §7.3: asistencia:grant-permissions no concede nada y falla si algún permiso está retirado', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant] = provisionCoreTenant('asist-cmd-ret');
    asistenciaRevokeAll($tenant);

    $owner = DB::connection('pgsql_owner');
    $owner->table('permissions')->where('code', 'asistencia.leer')->update(['retired_at' => now()]);

    try {
        test()->artisan('asistencia:grant-permissions')
            ->expectsOutputToContain('permisos retirados en el registro (retired_at informado): asistencia.leer')
            ->assertFailed();

        expect(app(TenantContext::class)->runFor($tenant->id, fn (): int => asistenciaGrantCount()))->toBe(0);
    } finally {
        $owner->table('permissions')->where('code', 'asistencia.leer')->update(['retired_at' => null]);
    }
});

test('CA-ACAD-174 RN-ACAD-182 RN-PERM-04 ADR-044 §4.1: asistencia.leer admite unidad_familiar y el resto de acciones y configuracion_asistencia.* no (422); aprobar admite grupo y no clase', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant, $admin] = provisionCoreTenant('asist-scopes-b');
    contractModule($tenant, 'asistencia');
    $role = fn (string $code, string $permission, string $scope) => Tt::send($tenant, $admin, 'POST', '/roles', [
        'code' => $code, 'name' => $code, 'permissions' => [['code' => $permission, 'effect' => 'allow', 'scope' => $scope]],
    ]);

    expect($role('r_leer_uf', 'asistencia.leer', 'unidad_familiar')->status())->toBe(201)
        ->and($role('r_act_uf', 'asistencia.actualizar', 'unidad_familiar')->status())->toBe(422)
        ->and($role('r_apr_uf', 'asistencia.aprobar', 'unidad_familiar')->status())->toBe(422)
        ->and($role('r_apr_cla', 'asistencia.aprobar', 'clase')->status())->toBe(422)
        ->and($role('r_apr_gru', 'asistencia.aprobar', 'grupo')->status())->toBe(201)
        ->and($role('r_apr_tod', 'asistencia.aprobar', 'todos')->status())->toBe(201)
        ->and($role('r_cfg_gru', 'configuracion_asistencia.actualizar', 'grupo')->status())->toBe(422)
        ->and($role('r_cfg_tod', 'configuracion_asistencia.actualizar', 'todos')->status())->toBe(201);
});

test('CA-ACAD-174 RN-PERM-04 ADR-044 §4.1: conceder asistencia.crear con unidad_familiar o departamento a un rol da 422 (ámbito no admitido); con clase y con grupo, 201', function (): void {
    test()->artisan('platform:sync-registry')->assertSuccessful();
    [$tenant, $admin] = provisionCoreTenant('asist-scopes');
    contractModule($tenant, 'asistencia');
    $role = fn (string $code, string $scope) => Tt::send($tenant, $admin, 'POST', '/roles', [
        'code' => $code, 'name' => $code, 'permissions' => [['code' => 'asistencia.crear', 'effect' => 'allow', 'scope' => $scope]],
    ]);

    expect($role('rol_uf', 'unidad_familiar')->status())->toBe(422)
        ->and($role('rol_dep', 'departamento')->status())->toBe(422)
        ->and($role('rol_pro', 'propios')->status())->toBe(422)
        ->and($role('rol_cla', 'clase')->status())->toBe(201)
        ->and($role('rol_gru', 'grupo')->status())->toBe(201);
});
