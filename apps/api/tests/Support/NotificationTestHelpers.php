<?php

// Ayudantes de los tests del motor de avisos (REQ-CORE-007, 1.19a-1).

use App\Models\Person;
use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationBatchResult;
use App\Modules\Core\Domain\Notifier;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

/**
 * Centro con un usuario activo por cada idioma pedido.
 *
 * @param  list<string>  $locales
 * @return array{0: Tenant, 1: list<User>}
 */
function notifTenant(string $slug, array $locales = ['es-ES']): array
{
    [$tenant] = provisionCoreTenant($slug);
    $users = notifInTenant($tenant, static function () use ($locales, $slug): array {
        $users = [];

        foreach ($locales as $i => $locale) {
            $users[] = User::factory()
                ->for(Person::factory()->create(['locale' => $locale, 'given_name' => 'Marta']))
                ->create(['email' => "dest{$i}-{$slug}@example.com", 'status' => UserStatus::Activo]);
        }

        return $users;
    });
    Cache::forget("tenant-resolution:{$slug}");

    return [$tenant, $users];
}

function notifInTenant(Tenant $tenant, Closure $callback): mixed
{
    return app(TenantContext::class)->runFor($tenant->id, $callback);
}

/** @param list<int> $ids */
function notifSend(Tenant $tenant, array $ids, string $type = 'prueba.aviso', ?string $idempotencyKey = null, ?string $originKey = null, ?string $link = '/avisos'): NotificationBatchResult
{
    return notifInTenant($tenant, fn (): NotificationBatchResult => app(Notifier::class)->notify(
        $type,
        $ids,
        $type === 'prueba.aviso' ? ['referencia' => 'R-1', 'alumno' => 'Lucía'] : [],
        in_array($type, ['prueba.aviso', 'prueba.urgente'], true) ? $link : null,
        originKey: $originKey,
        idempotencyKey: $idempotencyKey,
    ));
}

/** @return array{notifications: int, deliveries: int} */
function notifCounts(Tenant $tenant): array
{
    return notifInTenant($tenant, static fn (): array => [
        'notifications' => Notification::count(),
        'deliveries' => NotificationDelivery::count(),
    ]);
}

/** El administrador del centro que crea `notifTenant()`. */
function notifAdmin(Tenant $tenant): User
{
    return notifInTenant($tenant, static fn (): User => User::query()->where('email', 'admin@example.com')->sole());
}
