<?php

use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * REQ-CORE-007 (1.19a-1): `REQ-COM` `api.md §1.1`, `/me/notifications*`.
 */
beforeEach(fn () => Queue::fake());

afterEach(function (): void {
    Carbon::setTestNow();
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

/** @return list<array<string, mixed>> */
function myNotifications(Tenant $tenant, object $user, string $query = ''): array
{
    return test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications'.$query))->assertOk()->json('data');
}

test('CA-COM-007 api.md §1.1: el listado devuelve solo los avisos propios, del más reciente al más antiguo, con el texto compuesto', function (): void {
    [$tenant, [$a, $b]] = notifTenant('mine-list', ['es-ES', 'es-ES']);
    Carbon::setTestNow(now()->subMinute());
    $old = notifSend($tenant, [$a->id])->notificationIds[$a->id];
    Carbon::setTestNow();
    $new = notifSend($tenant, [$a->id, $b->id], 'prueba.urgente')->notificationIds[$a->id];

    $data = myNotifications($tenant, $a);

    expect(array_column($data, 'public_id'))->toBe([$new, $old])
        ->and(array_keys($data[1]))->toBe(['public_id', 'type', 'category', 'title', 'body', 'link', 'read_at', 'created_at'])
        ->and($data[1]['type'])->toBe('prueba.aviso')
        ->and($data[1]['category'])->toBe('servicio_educativo')
        ->and($data[1]['title'])->not->toContain('prueba.notifications')
        ->and($data[1]['body'])->toContain('Lucía')
        ->and($data[1]['link'])->toBe('/avisos')
        ->and($data[1]['read_at'])->toBeNull();
});

test('CA-COM-006 RN-COM-07: los mismos avisos salen en el idioma actual del usuario', function (): void {
    [$tenant, [$user]] = notifTenant('mine-locale', ['de']);
    notifInTenant($tenant, static function (): void {
        TenantSetting::query()->sole()->fill(['active_locales' => ['es-ES', 'en', 'de', 'fr']])->save();
    });
    notifSend($tenant, [$user->id]);
    $german = myNotifications($tenant, $user)[0];

    expect($german['title'])->toBe(trans('prueba.notifications.aviso.title', ['referencia' => 'R-1', 'alumno' => 'Lucía'], 'de'));

    notifInTenant($tenant, static function () use ($user): void {
        $user->person->fill(['locale' => 'fr'])->save();
    });
    $french = myNotifications($tenant, $user->fresh() ?? $user)[0];

    expect($french['public_id'])->toBe($german['public_id'])
        ->and($french['title'])->toBe(trans('prueba.notifications.aviso.title', ['referencia' => 'R-1', 'alumno' => 'Lucía'], 'fr'))
        ->and($french['title'])->not->toBe($german['title']);
});

test('api.md §2: el listado pagina por cursor sin repetir ni saltar, también con la misma marca de tiempo', function (): void {
    [$tenant, [$user]] = notifTenant('mine-cursor');
    Carbon::setTestNow(now()->startOfSecond());

    for ($i = 0; $i < 3; $i++) {
        notifSend($tenant, [$user->id], 'prueba.urgente');
    }

    $seen = [];
    $cursor = null;

    do {
        $response = test()->actingAs($user)
            ->getJson(coreApiUrl($tenant->slug, '/me/notifications?limit=2'.($cursor === null ? '' : '&cursor='.urlencode($cursor))))
            ->assertOk();
        $seen = [...$seen, ...array_column($response->json('data'), 'public_id')];
        $cursor = $response->json('meta.next_cursor');
    } while ($response->json('meta.has_more') === true);

    expect($seen)->toHaveCount(3)->and(array_unique($seen))->toHaveCount(3)->and($cursor)->toBeNull();

    $first = test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications?limit=2'))->json('meta.next_cursor');
    test()->actingAs($user)
        ->getJson(coreApiUrl($tenant->slug, '/me/notifications?unread=true&cursor='.urlencode($first)))
        ->assertStatus(422);
});

test('api.md §2: un filtro desconocido o mal formado es 422', function (string $query): void {
    [$tenant, [$user]] = notifTenant('mine-filters');

    test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications'.$query))->assertStatus(422);
})->with(['?unread=1', '?otro=x', '?limit=0', '?cursor=basura']);

test('REQ-CORE-007: marcar uno es idempotente, el recuento y unread=true lo reflejan', function (): void {
    [$tenant, [$user]] = notifTenant('mine-read');
    $first = notifSend($tenant, [$user->id])->notificationIds[$user->id];
    $second = notifSend($tenant, [$user->id])->notificationIds[$user->id];

    $url = coreApiUrl($tenant->slug, "/me/notifications/{$first}/read");
    $readAt = test()->actingAs($user)->postJson($url)->assertOk()->json('data.read_at');

    Carbon::setTestNow(now()->addMinutes(5));
    test()->actingAs($user)->postJson($url)->assertOk()->assertJsonPath('data.read_at', $readAt);

    expect($readAt)->not->toBeNull()
        ->and(array_column(myNotifications($tenant, $user, '?unread=true'), 'public_id'))->toBe([$second])
        ->and(myNotifications($tenant, $user, '?unread=false'))->toHaveCount(2);

    test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications/unread-count'))
        ->assertOk()->assertExactJson(['data' => ['count' => 1]])
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('INV-003 funcional.md §12.8: marcar todos como leídos es idempotente, deja autoría y no escribe en audit_logs', function (): void {
    [$tenant, [$user, $other]] = notifTenant('mine-read-all', ['es-ES', 'es-ES']);
    $one = notifSend($tenant, [$user->id, $other->id])->notificationIds[$user->id];
    notifSend($tenant, [$user->id]);
    notifSend($tenant, [$user->id]);
    test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications/unread-count'))->assertOk();
    $before = notifInTenant($tenant, fn (): int => DB::table('audit_logs')->count());

    test()->actingAs($user)->postJson(coreApiUrl($tenant->slug, "/me/notifications/{$one}/read"))->assertOk();
    test()->actingAs($user)->postJson(coreApiUrl($tenant->slug, '/me/notifications/read-all'))
        ->assertOk()->assertExactJson(['data' => ['updated' => 2]]);
    test()->actingAs($user)->postJson(coreApiUrl($tenant->slug, '/me/notifications/read-all'))
        ->assertOk()->assertExactJson(['data' => ['updated' => 0]]);

    notifInTenant($tenant, function () use ($user, $other, $before): void {
        expect(Notification::query()->where('recipient_user_id', $user->id)->whereNull('read_at')->count())->toBe(0)
            ->and(Notification::query()->where('recipient_user_id', $user->id)->pluck('updated_by')->unique()->all())->toBe([$user->id])
            ->and(Notification::query()->where('recipient_user_id', $other->id)->whereNull('read_at')->count())->toBe(1)
            ->and(DB::table('audit_logs')->count())->toBe($before);
    });
});

test('CA-COM-007 INV-001: el aviso de otro usuario responde 404 igual que uno inexistente y sigue sin leer', function (): void {
    [$tenant, [$a, $b]] = notifTenant('mine-foreign', ['es-ES', 'es-ES']);
    $theirs = notifSend($tenant, [$b->id])->notificationIds[$b->id];

    $foreign = test()->actingAs($a)->postJson(coreApiUrl($tenant->slug, "/me/notifications/{$theirs}/read"))->assertNotFound()->json();
    $missing = test()->actingAs($a)
        ->postJson(coreApiUrl($tenant->slug, '/me/notifications/01HZZZZZZZZZZZZZZZZZZZZZZZ/read'))->assertNotFound()->json();
    unset($foreign['request_id'], $foreign['instance'], $missing['request_id'], $missing['instance']);

    expect($foreign)->toBe($missing)
        ->and(myNotifications($tenant, $a))->toBe([])
        ->and(myNotifications($tenant, $b)[0]['read_at'])->toBeNull();
    test()->actingAs($a)->postJson(coreApiUrl($tenant->slug, '/me/notifications/read-all'))->assertExactJson(['data' => ['updated' => 0]]);
});

test('CA-COM-012 INV-001: ningún endpoint devuelve, modifica ni cuenta avisos de otro centro', function (): void {
    [$one, [$a]] = notifTenant('mine-t1');
    [$two, [$b]] = notifTenant('mine-t2');
    $mine = notifSend($one, [$a->id])->notificationIds[$a->id];
    $theirs = notifSend($two, [$b->id])->notificationIds[$b->id];
    notifSend($two, [$b->id]);

    expect(array_column(myNotifications($one, $a), 'public_id'))->toBe([$mine]);
    test()->actingAs($a)->getJson(coreApiUrl($one->slug, '/me/notifications/unread-count'))->assertExactJson(['data' => ['count' => 1]]);
    test()->actingAs($a)->postJson(coreApiUrl($one->slug, "/me/notifications/{$theirs}/read"))->assertNotFound();
    test()->actingAs($a)->postJson(coreApiUrl($one->slug, '/me/notifications/read-all'))->assertExactJson(['data' => ['updated' => 1]]);
    // La sesión de un centro no vale en el host del otro.
    test()->actingAs($a)->getJson(coreApiUrl($two->slug, '/me/notifications'))->assertUnauthorized();

    notifInTenant($two, fn () => expect(Notification::query()->whereNull('read_at')->count())->toBe(2));
});

test('RN-COM-14: los caducados no se muestran, ni se cuentan ni se pueden marcar', function (): void {
    [$tenant, [$user]] = notifTenant('mine-expired');
    $id = notifSend($tenant, [$user->id])->notificationIds[$user->id];
    notifInTenant($tenant, fn () => Notification::query()->where('public_id', $id)->update(['expires_at' => now()->subSecond()]));

    expect(myNotifications($tenant, $user))->toBe([]);
    test()->actingAs($user)->getJson(coreApiUrl($tenant->slug, '/me/notifications/unread-count'))->assertExactJson(['data' => ['count' => 0]]);
    test()->actingAs($user)->postJson(coreApiUrl($tenant->slug, "/me/notifications/{$id}/read"))->assertNotFound();
    test()->actingAs($user)->postJson(coreApiUrl($tenant->slug, '/me/notifications/read-all'))->assertExactJson(['data' => ['updated' => 0]]);
});

test('api.md §1.1: el sondeo tiene límite de ritmo por usuario, con Retry-After', function (): void {
    [$tenant, [$user, $other]] = notifTenant('mine-rate', ['es-ES', 'es-ES']);
    config(['core.notification_unread_rate_limit.attempts' => 2]);
    $url = coreApiUrl($tenant->slug, '/me/notifications/unread-count');

    test()->actingAs($user)->getJson($url)->assertOk();
    test()->actingAs($user)->getJson($url)->assertOk();
    test()->actingAs($user)->getJson($url)->assertStatus(429)->assertHeader('Retry-After');
    test()->actingAs($other)->getJson($url)->assertOk();
});

test('CA-COM-015 RN-COM-18: el sondeo no refresca la sesión y, pasado el plazo, responde 401 y la cierra', function (): void {
    [$tenant, [$user]] = notifTenant('mine-idle');
    $url = coreApiUrl($tenant->slug, '/me/notifications/unread-count');
    $timeout = (int) config('auth-local.session_timeout_default_minutes');
    $start = now();

    test()->actingAs($user);

    // Un sondeo por minuto: la marca de actividad no se mueve.
    foreach ([1, intdiv($timeout, 2), $timeout - 1] as $minute) {
        Carbon::setTestNow($start->copy()->addMinutes($minute));
        test()->getJson($url)->assertOk();
        expect(session('pge_last_activity_at'))->toBe($start->timestamp);
    }

    Carbon::setTestNow($start->copy()->addMinutes($timeout + 1));
    test()->getJson($url)->assertUnauthorized();
    test()->assertGuest('web');
});

test('CA-COM-015: cualquier otra petición sí refresca la sesión', function (string $path): void {
    [$tenant, [$user]] = notifTenant('mine-refresh');
    $start = now();
    test()->actingAs($user);

    Carbon::setTestNow($start->copy()->addMinutes(2));
    test()->getJson(coreApiUrl($tenant->slug, $path))->assertOk();

    expect(session('pge_last_activity_at'))->toBe($start->timestamp + 120);
})->with(['/me', '/me/notifications']);

test('INV-002: sin sesión, los avisos propios responden 401', function (string $method, string $path): void {
    [$tenant] = notifTenant('mine-anon');

    test()->json($method, coreApiUrl($tenant->slug, $path))->assertUnauthorized();
})->with([
    ['GET', '/me/notifications'],
    ['GET', '/me/notifications/unread-count'],
]);
