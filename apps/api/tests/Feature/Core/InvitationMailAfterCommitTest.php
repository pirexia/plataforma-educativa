<?php

use App\Modules\Backoffice\Application\PlatformAdminManagementService;
use App\Modules\Backoffice\Domain\PlatformRole;
use App\Modules\Backoffice\Infrastructure\Mail\PlatformAdminInvitationMail;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Modules\Core\Domain\TenantProvisioner;
use App\Modules\Core\Infrastructure\Mail\InvitationMail;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Issue #189 (REQ-CORE, RN-CORE-19): el correo de invitación no sale hasta que la
 * transacción que persiste su token se confirma. Con la cola `sync` de los tests,
 * un despacho sin `afterCommit` envía el correo en el acto.
 */
beforeEach(function (): void {
    Mail::fake();
    $this->artisan('platform:sync-registry')->run();

    $this->tenant = Tenant::factory()->create();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Ejecuta `$action` en una transacción que después se revierte.
 */
function rollBackAfter(?string $connection, Closure $action): void
{
    expect(fn () => DB::connection($connection)->transaction(function () use ($action): void {
        $action();

        throw new RuntimeException('rollback provocado');
    }))->toThrow(RuntimeException::class, 'rollback provocado');
}

test('issue #189: si el aprovisionamiento del centro se revierte, no se envía la invitación', function (): void {
    rollBackAfter(null, fn () => app(TenantProvisioner::class)->provision(
        $this->tenant,
        TenantInitialSettings::defaults(),
        new TenantAdministrator('admin@example.com', 'Ana', 'Perez'),
    ));

    Mail::assertNothingSent();
});

test('issue #189: al confirmarse el aprovisionamiento, la invitación se envía una vez', function (): void {
    DB::transaction(function (): void {
        app(TenantProvisioner::class)->provision(
            $this->tenant,
            TenantInitialSettings::defaults(),
            new TenantAdministrator('admin@example.com', 'Ana', 'Perez'),
        );

        Mail::assertNothingSent();
    });

    Mail::assertSent(InvitationMail::class, 1);
});

test('issue #189: si el alta de un administrador de plataforma se revierte, no se envía la invitación', function (): void {
    // `pgsql_platform` no va envuelta en la transacción del test, pero el gestor de pruebas de Laravel ejecuta los
    // callbacks al volver al nivel 1: se añade un nivel para que el COMMIT del servicio no cuente como definitivo.
    DB::connection('pgsql_platform')->transaction(fn () => rollBackAfter('pgsql_platform', fn () => app(PlatformAdminManagementService::class)->create(
        'revertida@example.com',
        'Revertida',
        'es-ES',
        PlatformRole::Superadministrador,
    )));

    Mail::assertNotSent(PlatformAdminInvitationMail::class);
});
