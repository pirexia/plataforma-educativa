<?php

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Modules\Core\Infrastructure\Console\GrantNotificationPermissionsCommand;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `permisos.md §1.1, §3`: catálogo, siembra y
 * concesión a centros existentes de los permisos del motor de avisos (`INV-002`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

const NOTIFICATION_CODES = ['configuracion_avisos.actualizar', 'configuracion_avisos.leer', 'entrega_aviso.leer'];

/** @return array<string, list<string>> rol => concesiones «código:ámbito» de avisos */
function notificationGrants(Tenant $tenant): array
{
    return app(TenantContext::class)->runFor($tenant->id, function (): array {
        $grants = [];

        foreach (PermissionRole::query()->with('role')->whereIn('permission_code', NOTIFICATION_CODES)->orderBy('permission_code')->get() as $grant) {
            $grants[$grant->role->code][] = "{$grant->permission_code}:{$grant->scope}";
        }

        ksort($grants);

        return $grants;
    });
}

const EXPECTED_NOTIFICATION_GRANTS = [
    'administrador_centro' => ['configuracion_avisos.actualizar:todos', 'configuracion_avisos.leer:todos', 'entrega_aviso.leer:todos'],
    'direccion' => ['configuracion_avisos.actualizar:todos', 'configuracion_avisos.leer:todos', 'entrega_aviso.leer:todos'],
    'secretaria' => ['entrega_aviso.leer:todos'],
];

test('REQ-CORE-007: platform:sync-registry declara los tres permisos solo con ámbito todos y etiqueta en los cuatro idiomas', function (): void {
    test()->artisan('platform:sync-registry')->run();

    foreach (NOTIFICATION_CODES as $code) {
        $permission = Permission::query()->where('code', $code)->sole();

        expect($permission->module_code)->toBe('core')
            ->and($permission->applicable_scopes)->toBeNull()
            ->and($permission->is_special_category)->toBeFalse();

        foreach (['es', 'en', 'de', 'fr'] as $locale) {
            $resource = explode('.', $code)[0];
            expect(trans()->has("core.permissions.resources.{$resource}", $locale, false))->toBeTrue("{$resource} en {$locale}");
        }
    }
});

test('REQ-CORE-007: el alta de un centro siembra los permisos de avisos según permisos.md §3 y a nadie más', function (): void {
    [$tenant] = provisionCoreTenant('notif-perm-seed');

    expect(notificationGrants($tenant))->toBe(EXPECTED_NOTIFICATION_GRANTS);
});

test('REQ-CORE-007: core:grant-notification-permissions concede a un centro existente, es idempotente y no repone lo revocado', function (): void {
    [$tenant] = provisionCoreTenant('notif-perm-grant');
    $context = app(TenantContext::class);

    $context->runFor($tenant->id, fn () => PermissionRole::query()->whereIn('permission_code', NOTIFICATION_CODES)->get()->each->forceDelete());

    test()->artisan('core:grant-notification-permissions')->assertSuccessful();
    test()->artisan('core:grant-notification-permissions')->assertSuccessful();
    expect(notificationGrants($tenant))->toBe(EXPECTED_NOTIFICATION_GRANTS);

    // Revocada por el centro (borrado lógico): no vuelve (#980).
    $context->runFor($tenant->id, fn () => PermissionRole::query()->where('permission_code', 'entrega_aviso.leer')
        ->whereHas('role', fn ($q) => $q->where('code', 'secretaria'))->sole()->delete());
    test()->artisan('core:grant-notification-permissions')->assertSuccessful();

    expect(notificationGrants($tenant))->not->toHaveKey('secretaria');
});

test('REQ-CORE-007: core:grant-notification-permissions no concede nada si falta un permiso del registro o está retirado', function (string $method, string $message): void {
    [$tenant] = provisionCoreTenant('notif-perm-block');

    app(TenantContext::class)->runFor($tenant->id, fn () => PermissionRole::query()->whereIn('permission_code', NOTIFICATION_CODES)->get()->each->forceDelete());

    $command = $method === 'registered'
        ? new class extends GrantNotificationPermissionsCommand
        {
            protected function registeredPermissionCodes(array $codes): array
            {
                return [];
            }
        }
    : new class extends GrantNotificationPermissionsCommand
    {
        protected function retiredPermissionCodes(array $codes): array
        {
            return $codes;
        }
    };
    Artisan::registerCommand($command);

    test()->artisan('core:grant-notification-permissions')->expectsOutputToContain($message)->assertFailed();

    expect(notificationGrants($tenant))->toBe([]);
})->with([
    'sin sincronizar' => ['registered', 'platform:sync-registry'],
    'retirado' => ['retired', 'retirados'],
]);
