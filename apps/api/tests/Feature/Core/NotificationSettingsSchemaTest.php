<?php

use App\Models\AuditLog;
use App\Modules\Core\Domain\Models\NotificationPreference;
use App\Modules\Core\Domain\Models\NotificationTenantDefault;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `datos.md §1.3, §1.9`: preferencias, valores por
 * defecto del centro y datos del remitente (`INV-001`, `INV-003`, `RN-COM-06`,
 * `RN-COM-17`, `CA-COM-014`, `OPEN-COM-35`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** SQLSTATE del error de `$write` dentro de un *savepoint*, o `null` si no falla. */
function notifSettingsSqlState(Closure $write): ?string
{
    try {
        DB::transaction($write);
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }

    return null;
}

test('REQ-CORE-007 RN-COM-06 RN-COM-17: no se puede guardar desactivada una categoría obligatoria, y sí las demás', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-mandatory');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $mandatory = ['seguridad_cuenta', 'urgente', 'obligacion_contractual_legal'];

        foreach (NotificationCategory::cases() as $category) {
            $expected = in_array($category->value, $mandatory, true) ? '23514' : null;

            expect(notifSettingsSqlState(fn () => NotificationPreference::create([
                'user_id' => $admin->id, 'category' => $category, 'channel' => NotificationChannel::Email, 'enabled' => false,
            ])))->toBe($expected, "preferencia {$category->value}")
                ->and(notifSettingsSqlState(fn () => NotificationTenantDefault::create([
                    'category' => $category, 'channel' => NotificationChannel::Email, 'enabled' => false,
                ])))->toBe($expected, "valor del centro {$category->value}")
                ->and(notifSettingsSqlState(fn () => NotificationPreference::create([
                    'user_id' => $admin->id, 'category' => $category, 'channel' => NotificationChannel::Push, 'enabled' => true,
                ])))->toBeNull();
        }
    });
});

test('REQ-CORE-007: unicidad por (usuario, categoría, canal) y por (centro, categoría, canal), y vocabulario cerrado', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-unique');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $preference = ['user_id' => $admin->id, 'category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => false];
        $default = ['category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => false];
        NotificationPreference::create($preference);
        NotificationTenantDefault::create($default);

        expect(notifSettingsSqlState(fn () => NotificationPreference::create($preference)))->toBe('23505')
            ->and(notifSettingsSqlState(fn () => NotificationTenantDefault::create($default)))->toBe('23505')
            ->and(notifSettingsSqlState(fn () => DB::table('notification_preferences')->insert([...$preference, 'category' => 'otra', 'channel' => 'email', 'created_at' => now(), 'updated_at' => now()])))->toBe('23514')
            ->and(notifSettingsSqlState(fn () => DB::table('notification_tenant_defaults')->insert(['category' => 'urgente', 'channel' => 'paloma', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()])))->toBe('23514');
    });
});

test('REQ-CORE-007 INV-001: la RLS oculta las preferencias y valores de otro centro e impide referenciar a su usuario', function (): void {
    [$tenantA, $adminA] = provisionCoreTenant('notif-rls-a');
    [$tenantB, $adminB] = provisionCoreTenant('notif-rls-b');
    $context = app(TenantContext::class);

    $context->runFor($tenantA->id, function () use ($adminA): void {
        NotificationPreference::create(['user_id' => $adminA->id, 'category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => false]);
        NotificationTenantDefault::create(['category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => false]);
    });

    $context->runFor($tenantB->id, function () use ($adminA, $adminB): void {
        expect(DB::table('notification_preferences')->count())->toBe(0)
            ->and(DB::table('notification_tenant_defaults')->count())->toBe(0)
            ->and(NotificationPreference::count())->toBe(0)
            ->and(notifSettingsSqlState(fn () => NotificationPreference::create([
                'user_id' => $adminA->id, 'category' => NotificationCategory::Urgente, 'channel' => NotificationChannel::Email, 'enabled' => true,
            ])))->toBe('23503')
            ->and($adminB->id)->not->toBe($adminA->id);
    });
});

test('REQ-CORE-007 CA-COM-014 INV-003: cambiar una preferencia o un valor del centro deja auditoría con el valor anterior y el nuevo', function (): void {
    [$tenant, $admin] = provisionCoreTenant('notif-audit');

    app(TenantContext::class)->runFor($tenant->id, function () use ($admin): void {
        $preference = NotificationPreference::create(['user_id' => $admin->id, 'category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => true]);
        $default = NotificationTenantDefault::create(['category' => NotificationCategory::ServicioEducativo, 'channel' => NotificationChannel::Email, 'enabled' => true]);
        $preference->update(['enabled' => false]);
        $default->update(['enabled' => false]);

        foreach (['notification_preference', 'notification_tenant_default'] as $alias) {
            $updated = AuditLog::where('auditable_type', $alias)->where('event', 'updated')->sole();

            expect(AuditLog::where('auditable_type', $alias)->where('event', 'created')->count())->toBe(1)
                ->and(json_encode($updated->changes))->toContain('"enabled"', 'true', 'false');
        }
    });
});

test('REQ-CORE-007 OPEN-COM-35: el centro guarda nombre de remitente y Reply-To opcionales y con longitud acotada', function (): void {
    [$tenant] = provisionCoreTenant('notif-sender');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        $settings = TenantSetting::query()->sole();

        expect($settings->notification_sender_name)->toBeNull()
            ->and($settings->notification_reply_to)->toBeNull()
            ->and(notifSettingsSqlState(fn () => $settings->fresh()?->update(['notification_sender_name' => ''])))->toBe('23514')
            ->and(notifSettingsSqlState(fn () => $settings->fresh()?->update(['notification_sender_name' => str_repeat('a', 201)])))->toBe('23514')
            ->and(notifSettingsSqlState(fn () => $settings->fresh()?->update(['notification_reply_to' => 'a@'])))->toBe('23514')
            ->and(notifSettingsSqlState(fn () => $settings->fresh()?->update(['notification_reply_to' => str_repeat('a', 250).'@example.com'])))->toBe('23514');

        $settings->update(['notification_sender_name' => 'Secretaría Centro Ficticio', 'notification_reply_to' => 'secretaria@example.com']);
        $log = AuditLog::where('auditable_type', 'tenant_setting')->where('event', 'updated')->latest('id')->firstOrFail();

        expect(json_encode($log->changes, JSON_UNESCAPED_UNICODE))->toContain('Secretaría Centro Ficticio')
            ->not->toContain('secretaria@example.com');
    });
});

test('REQ-CORE-007: la traza tiene su índice (tenant_id, status, created_at), válido', function (): void {
    $index = DB::connection('pgsql_owner')->selectOne(
        "SELECT pg_get_indexdef(i.indexrelid) AS def, i.indisvalid AS valid FROM pg_index i WHERE i.indexrelid = 'notification_deliveries_tenant_status_created_idx'::regclass"
    );

    expect($index->def)->toContain('(tenant_id, status, created_at)')
        ->and($index->valid)->toBeTrue();
});

test('REQ-CORE-007: el listado sin filtro de la traza tiene su índice (tenant_id, created_at DESC, id DESC), válido (#1024)', function (): void {
    $index = DB::connection('pgsql_owner')->selectOne(
        "SELECT pg_get_indexdef(i.indexrelid) AS def, i.indisvalid AS valid FROM pg_index i WHERE i.indexrelid = 'notification_deliveries_tenant_created_idx'::regclass"
    );

    expect($index->def)->toContain('(tenant_id, created_at DESC, id DESC)')
        ->and($index->valid)->toBeTrue();
});
