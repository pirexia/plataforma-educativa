<?php

use App\Models\AuditLog;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Auth\Domain\LinkMethod;
use App\Modules\Auth\Domain\Models\AccountLockout;
use App\Modules\Auth\Domain\Models\LoginAttempt;
use App\Modules\Auth\Domain\Models\MfaChallenge;
use App\Modules\Auth\Domain\Models\UserIdentity;
use App\Modules\Auth\Domain\Models\UserMfaObligation;
use App\Modules\Auth\Infrastructure\Jobs\SendIdentityLinkedEmail;
use App\Modules\Auth\Infrastructure\Jobs\SendMfaChallengeCodeEmail;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\TestPasswordHash;

// funcional.md §E.4, §E.4.2, §E.4.6, api.md §E.2-§E.4. Login con Google:
// descubrimiento, arranque, callback y fusión de cuentas (REQ-AUTH-002, 1.4).

beforeEach(function (): void {
    config(['auth-local.oauth.driver' => 'fake']);
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

function fakeGoogleClaims(array $overrides = []): array
{
    return array_merge([
        'sub' => 'fake-sub-'.Str::random(8),
        'email' => 'persona-'.Str::random(6).'@example.com',
        'email_verified' => '1',
        'given_name' => 'Nombre',
        'family_name' => 'Apellidos',
    ], $overrides);
}

// CA-AUTH-200
test('CA-AUTH-200: con AUTH_OAUTH_DRIVER=none (por defecto), identity-providers devuelve data vacía', function (): void {
    config(['auth-local.oauth.driver' => 'none']);
    [$tenant] = provisionActiveUser('goog-200');

    test()->getJson(coreApiUrl($tenant->slug, '/auth/identity-providers'))
        ->assertOk()
        ->assertExactJson(['data' => [], 'meta' => ['total' => 0]]);
});

// api.md §F.6 (1.4b): la forma cambia de {provider} a {id, display_name_key}
// — id es el identificador opaco que la SPA copia en POST
// /auth/oauth-authorizations sin interpretarlo.
test('con el proveedor simulado configurado, identity-providers devuelve google', function (): void {
    [$tenant] = provisionActiveUser('goog-200b');

    test()->getJson(coreApiUrl($tenant->slug, '/auth/identity-providers'))
        ->assertOk()
        ->assertExactJson(['data' => [['id' => 'google', 'display_name_key' => 'auth.provider.google']], 'meta' => ['total' => 1]]);
});

// CA-AUTH-201, RN-AUTH-29
test('CA-AUTH-201: POST /auth/oauth-authorizations sin token CSRF se rechaza y no deja state en la sesión', function (): void {
    [$tenant] = provisionActiveUser('goog-201');

    app()->detectEnvironment(fn () => 'local');

    try {
        $response = test()->postJson(coreApiUrl($tenant->slug, '/auth/oauth-authorizations'), [
            'provider' => 'google', 'intent' => 'login',
        ]);

        expect($response->status())->toBeIn([403, 419]);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

// CA-AUTH-204, RN-AUTH-91
test('CA-AUTH-204: un callback con state que no coincide responde estado_no_valido sin crear sesión ni vínculo', function (): void {
    [$tenant] = provisionActiveUser('goog-204');
    [$authorizationUrl, $cookie] = beginFakeGoogleFlow($tenant->slug);

    $callback = withSessionCookie($cookie)
        ->get(coreApiUrl($tenant->slug, '/auth/oauth/google/callback?code=cualquiera&state=state-equivocado'))
        ->assertRedirect();

    expect(oauthCallbackResultCode($callback))->toBe('estado_no_valido');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(UserIdentity::query()->count())->toBe(0);
    });
});

// CA-AUTH-205
test('CA-AUTH-205: repetir el mismo code y state responde estado_no_valido la segunda vez y no crea una segunda sesión', function (): void {
    [$tenant, $user] = provisionActiveUser('goog-205', ['email' => 'repite@example.com']);
    [$authorizationUrl, $beginCookie] = beginFakeGoogleFlow($tenant->slug);

    $claims = fakeGoogleClaims(['email' => 'repite@example.com', 'email_verified' => '1']);

    $query = [];
    parse_str((string) parse_url($authorizationUrl, PHP_URL_QUERY), $query);
    $authorizePath = (string) parse_url($authorizationUrl, PHP_URL_PATH);

    $redirectToCallback = withSessionCookie($beginCookie)
        ->get($authorizePath.'?'.http_build_query(array_merge(['state' => $query['state'], 'submit' => '1'], $claims)))
        ->assertRedirect();

    $callbackUrl = $redirectToCallback->headers->get('Location');
    $callbackCookie = sessionCookieValue($redirectToCallback);

    $first = withSessionCookie($callbackCookie)->get($callbackUrl)->assertRedirect();
    expect(oauthCallbackResultCode($first))->toBeNull();

    $second = withSessionCookie(sessionCookieValue($first))->get($callbackUrl)->assertRedirect();
    expect(oauthCallbackResultCode($second))->toBe('estado_no_valido');

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        expect(UserIdentity::query()->where('user_id', $user->id)->count())->toBe(1)
            ->and(UserIdentity::query()->where('user_id', $user->id)->value('last_login_at'))->not->toBeNull(); // #1095
    });
});

test('REQ-AUTH-002 (#1095): con un vínculo ya existente y segundo factor, last_login_at se anota solo al superarlo', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-1095', ['email' => 'mfa-1095@example.com']);
    $claims = fakeGoogleClaims(['sub' => 'sub-1095', 'email' => 'mfa-1095@example.com', 'email_verified' => '1']);
    loginWithFakeGoogleFor($tenant->slug, $claims);
    resetSessionState();

    $secret = createConfirmedTotpFactor($tenant, $user);
    $lastLogin = fn () => app(TenantContext::class)->runFor($tenant->id, fn () => UserIdentity::query()->where('user_id', $user->id)->value('last_login_at'));
    app(TenantContext::class)->runFor($tenant->id, fn () => DB::table('user_identities')->update(['last_login_at' => null]));

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, $claims);
    expect(oauthCallbackResultCode($callback))->toBe('segundo_factor')->and($lastLogin())->toBeNull();

    withSessionCookie(sessionCookieValue($callback))
        ->postJson(coreApiUrl($tenant->slug, '/auth/mfa-verifications'), ['code' => currentTotpCode($secret)])
        ->assertOk();

    expect($lastLogin())->not->toBeNull();
});

// CA-AUTH-206
test('CA-AUTH-206: cancelar en Google responde cancelado, sin fila de fallo ni incremento de bloqueo', function (): void {
    [$tenant] = provisionActiveUser('goog-206');
    [$authorizationUrl, $beginCookie] = beginFakeGoogleFlow($tenant->slug);

    $query = [];
    parse_str((string) parse_url($authorizationUrl, PHP_URL_QUERY), $query);
    $authorizePath = (string) parse_url($authorizationUrl, PHP_URL_PATH);

    $redirectToCallback = withSessionCookie($beginCookie)
        ->get($authorizePath.'?'.http_build_query(['state' => $query['state'], 'submit' => '1', 'cancel' => '1']))
        ->assertRedirect();

    $callback = withSessionCookie(sessionCookieValue($redirectToCallback))
        ->get($redirectToCallback->headers->get('Location'))
        ->assertRedirect();

    expect(oauthCallbackResultCode($callback))->toBe('cancelado');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(LoginAttempt::query()->count())->toBe(0);
    });
});

// CA-AUTH-207, RN-AUTH-93
test('CA-AUTH-207: ninguna respuesta del callback lleva code, state, token, correo, public_id ni datos personales', function (): void {
    [$tenant] = provisionActiveUser('goog-207', ['email' => 'nadie-207@example.com']);

    $cases = [];

    // estado_no_valido
    [, $cookie1] = beginFakeGoogleFlow($tenant->slug);
    $cases[] = withSessionCookie($cookie1)
        ->get(coreApiUrl($tenant->slug, '/auth/oauth/google/callback?code=x&state=malo'))
        ->assertRedirect();

    // sin_cuenta
    [$url2, $cookie2] = beginFakeGoogleFlow($tenant->slug);
    $cases[] = completeFakeGoogleFlow($url2, $cookie2, fakeGoogleClaims(['email' => 'sin-cuenta-207@example.com']));

    // login completo (sin código, es el caso de éxito)
    [$url3, $cookie3] = beginFakeGoogleFlow($tenant->slug);
    $cases[] = completeFakeGoogleFlow($url3, $cookie3, fakeGoogleClaims(['email' => 'nadie-207@example.com', 'email_verified' => '1']));

    foreach ($cases as $case) {
        $location = (string) $case->headers->get('Location');

        expect($location)->not->toContain('code=')
            ->and($location)->not->toContain('state=')
            ->and($location)->not->toContain('token')
            ->and($location)->not->toContain('%40') // correo url-encoded
            ->and($location)->not->toContain('@');
    }
});

// CA-AUTH-208, RN-AUTH-88
test('CA-AUTH-208: fusión automática crea un solo vínculo, inicia sesión y no toca ningún dato del usuario', function (): void {
    Queue::fake();
    [$tenant, $user, $password] = provisionActiveUser('goog-208', [
        'email' => 'fusion-208@example.com',
    ], ['locale' => 'fr']);

    $before = $user->only(['password', 'status', 'email', 'person_id']);

    $cookie = loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'email' => 'fusion-208@example.com',
        'email_verified' => '1',
    ]));

    withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/me'))->assertOk();

    app(TenantContext::class)->runFor($tenant->id, function () use ($user, $before): void {
        $identities = UserIdentity::query()->where('user_id', $user->id)->get();
        expect($identities)->toHaveCount(1);
        expect($identities->first()->link_method)->toBe(LinkMethod::FusionAutomatica);
        expect($identities->first()->last_login_at)->not->toBeNull(); // #1095

        $fresh = User::query()->find($user->id);
        expect($fresh->only(['password', 'status', 'email', 'person_id']))->toBe($before);
        expect($fresh->person->locale)->toBe('fr');
    });
});

// CA-AUTH-209, RN-AUTH-74
test('CA-AUTH-209: la fusión audita un created sobre user_identity y un login, nunca un updated sobre user', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-209', ['email' => 'audit-209@example.com']);

    loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'email' => 'audit-209@example.com',
        'email_verified' => '1',
    ]));

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(AuditLog::query()->where('auditable_type', 'user_identity')->where('event', 'created')->count())->toBe(1);
        expect(AuditLog::query()->where('auditable_type', 'user')->where('event', 'login')->count())->toBe(1);
        expect(AuditLog::query()->where('auditable_type', 'user')->where('event', 'updated')->count())->toBe(0);
    });
});

// CA-AUTH-210, RN-AUTH-97
test('CA-AUTH-210: la fusión encola el aviso al titular', function (): void {
    Queue::fake();
    [$tenant] = provisionActiveUser('goog-210', ['email' => 'aviso-210@example.com']);

    loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'email' => 'aviso-210@example.com',
        'email_verified' => '1',
    ]));

    Queue::assertPushed(SendIdentityLinkedEmail::class, function ($job): bool {
        return $job->linkMethod === 'fusion_automatica';
    });
});

// CA-AUTH-211, RN-AUTH-87, §E.4.6
test('CA-AUTH-211: email_verified=false con cuenta existente responde exactamente igual que sin cuenta', function (): void {
    [$tenant] = provisionActiveUser('goog-211', ['email' => 'existe-211@example.com']);

    [$url1, $cookie1] = beginFakeGoogleFlow($tenant->slug);
    $withAccount = completeFakeGoogleFlow($url1, $cookie1, fakeGoogleClaims([
        'email' => 'existe-211@example.com', 'email_verified' => '0',
    ]));

    [$url2, $cookie2] = beginFakeGoogleFlow($tenant->slug);
    $withoutAccount = completeFakeGoogleFlow($url2, $cookie2, fakeGoogleClaims([
        'email' => 'no-existe-211@example.com', 'email_verified' => '0',
    ]));

    expect(oauthCallbackResultCode($withAccount))->toBe('sin_cuenta')
        ->and(oauthCallbackResultCode($withoutAccount))->toBe('sin_cuenta')
        ->and($withAccount->headers->get('Location'))->toBe($withoutAccount->headers->get('Location'))
        ->and($withAccount->getContent())->toBe($withoutAccount->getContent());

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(UserIdentity::query()->count())->toBe(0);
    });
});

// RN-AUTH-99, OPEN-AUTH-31, funcional.md §E.4.2 caso "d", §E.0.2 contradicción 1.
// El caso central de la regla: email_verified=true (a diferencia de
// CA-AUTH-211, que solo cubre el camino email_verified=false) y NINGÚN
// usuario local con ese correo. La interpretación restrictiva decidida
// el 2026-08-31 dice que este camino no crea nada — nunca un usuario,
// nunca una persona, nunca un vínculo — y difiere el aprovisionamiento
// automático a REQ-AUTH-004/1.4b. Sin este test, un cambio futuro que
// reintrodujera el punto 3 literal de REQ-AUTH-002 ("si no existe: crear
// un nuevo usuario con los datos de Google") pasaría el resto de la
// batería sin que nada lo detectara.
test('RN-AUTH-99: email_verified=true sin ningún usuario local con ese correo no crea usuario, persona ni vínculo', function (): void {
    // Un usuario ya existente (correo distinto) para que el recuento no
    // sea "cero por tenant vacío" sino "el mismo de antes": una prueba
    // más fuerte de que no se creó nada nuevo.
    [$tenant] = provisionActiveUser('goog-099', ['email' => 'ya-existe-099@example.com']);

    [$usersBefore, $peopleBefore] = app(TenantContext::class)->runFor($tenant->id, function (): array {
        return [User::query()->count(), Person::query()->count()];
    });

    [$url, $cookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $cookie, fakeGoogleClaims([
        'email' => 'nadie-con-este-correo-099@example.com',
        'email_verified' => '1',
    ]));

    expect(oauthCallbackResultCode($callback))->toBe('sin_cuenta');

    app(TenantContext::class)->runFor($tenant->id, function () use ($usersBefore, $peopleBefore): void {
        expect(User::query()->count())->toBe($usersBefore)
            ->and(User::query()->where('email', 'nadie-con-este-correo-099@example.com')->exists())->toBeFalse()
            ->and(Person::query()->count())->toBe($peopleBefore)
            ->and(UserIdentity::query()->count())->toBe(0);
    });

    // No se creó sesión autenticada tampoco: la misma sesión que hizo el
    // callback sigue siendo anónima, no una con guard 'web' autenticado.
    $stillAnonymous = withSessionCookie(sessionCookieValue($callback))
        ->getJson(coreApiUrl($tenant->slug, '/me'));

    expect($stillAnonymous->status())->toBe(401);
});

// CA-AUTH-212, RN-AUTH-86
test('CA-AUTH-212: un usuario ya vinculado que cambia su correo en Google sigue entrando en la misma cuenta', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-212', ['email' => 'original-212@example.com']);
    $sub = 'sub-cambia-212';

    loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'sub' => $sub, 'email' => 'original-212@example.com', 'email_verified' => '1',
    ]));

    app(TenantContext::class)->runFor($tenant->id, fn () => DB::table('user_identities')->update(['last_login_at' => null]));

    // Mismo sub, correo distinto en Google — RN-AUTH-86: el correo ya no
    // importa una vez hay vínculo.
    $secondCookie = loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'sub' => $sub, 'email' => 'nuevo-212@gmail.com', 'email_verified' => '1',
    ]));

    $me = withSessionCookie($secondCookie)->getJson(coreApiUrl($tenant->slug, '/me'))->assertOk();
    expect($me->json('public_id'))->toBe($user->public_id);

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        expect(UserIdentity::query()->where('user_id', $user->id)->count())->toBe(1);
    });
});

// CA-AUTH-213, RN-AUTH-86
test('CA-AUTH-213: un sub vinculado a A entra como A aunque el correo actual sea el de B', function (): void {
    Queue::fake();
    [$tenant, $userA] = provisionActiveUser('goog-213', ['email' => 'usuario-a-213@example.com']);
    $userB = app(TenantContext::class)->runFor($tenant->id, function (): User {
        $person = Person::factory()->create();

        return User::factory()->for($person)->create([
            'email' => 'usuario-b-213@example.com', 'status' => UserStatus::Activo,
        ]);
    });

    $sub = 'sub-compartido-213';
    loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'sub' => $sub, 'email' => 'usuario-a-213@example.com', 'email_verified' => '1',
    ]));

    // El sub sigue vinculado a A; llega un callback con ESE sub pero el
    // correo que hoy tiene B.
    $cookie = loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'sub' => $sub, 'email' => 'usuario-b-213@example.com', 'email_verified' => '1',
    ]));

    $me = withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/me'))->assertOk();
    expect($me->json('public_id'))->toBe($userA->public_id)
        ->and($me->json('public_id'))->not->toBe($userB->public_id);
});

// CA-AUTH-214, RN-AUTH-90, INV-001
test('CA-AUTH-214: la misma cuenta de Google vinculada en dos tenants resuelve al usuario de cada uno, sin fuga', function (): void {
    Queue::fake();
    [$tenantA, $userA] = provisionActiveUser('goog-214-a', ['email' => 'a@example.com']);
    [$tenantB, $userB] = provisionActiveUser('goog-214-b', ['email' => 'b@example.com']);
    $sub = 'sub-multitenant-214';

    loginWithFakeGoogleFor($tenantA->slug, fakeGoogleClaims(['sub' => $sub, 'email' => 'a@example.com', 'email_verified' => '1']));
    $cookieB = loginWithFakeGoogleFor($tenantB->slug, fakeGoogleClaims(['sub' => $sub, 'email' => 'b@example.com', 'email_verified' => '1']));

    $me = withSessionCookie($cookieB)->getJson(coreApiUrl($tenantB->slug, '/me'))->assertOk();
    expect($me->json('public_id'))->toBe($userB->public_id);

    app(TenantContext::class)->runFor($tenantA->id, function () use ($userA): void {
        expect(UserIdentity::query()->where('user_id', $userA->id)->where('subject', 'sub-multitenant-214')->count())->toBe(1);
    });
    app(TenantContext::class)->runFor($tenantB->id, function () use ($userB): void {
        expect(UserIdentity::query()->where('user_id', $userB->id)->where('subject', 'sub-multitenant-214')->count())->toBe(1);
    });
});

// CA-AUTH-216, CA-AUTH-217, RN-AUTH-94
test('CA-AUTH-216/CA-AUTH-217: con TOTP confirmado, el callback abre desafío y no crea sesión; superarlo crea la sesión con method=google', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-216', ['email' => 'totp-216@example.com']);
    $secret = createConfirmedTotpFactor($tenant, $user);

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, fakeGoogleClaims([
        'email' => 'totp-216@example.com', 'email_verified' => '1',
    ]));

    expect(oauthCallbackResultCode($callback))->toBe('segundo_factor');

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        expect(MfaChallenge::query()->where('user_id', $user->id)->whereNull('consumed_at')->count())->toBe(1);
        expect(UserIdentity::query()->where('user_id', $user->id)->count())->toBe(0);
    });

    $verify = withSessionCookie(sessionCookieValue($callback))
        ->postJson(coreApiUrl($tenant->slug, '/auth/mfa-verifications'), ['code' => currentTotpCode($secret)])
        ->assertOk();

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        expect(UserIdentity::query()->where('user_id', $user->id)->count())->toBe(1);
        expect(LoginAttempt::query()->where('outcome', 'exito')->where('method', 'google')->count())->toBe(1);
        expect(UserIdentity::query()->where('user_id', $user->id)->value('last_login_at'))->not->toBeNull(); // #1095
    });
});

// CA-AUTH-237, api.md §E.5b
test('CA-AUTH-237: GET /auth/mfa-challenges desde la sesión que abrió el desafío devuelve el mismo recurso que el 202, sin datos sensibles', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-237', ['email' => 'totp-237@example.com']);
    createConfirmedTotpFactor($tenant, $user);

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, fakeGoogleClaims([
        'email' => 'totp-237@example.com', 'email_verified' => '1',
    ]));
    expect(oauthCallbackResultCode($callback))->toBe('segundo_factor');

    $cookie = sessionCookieValue($callback);
    $read = withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))->assertOk();

    expect($read->json('method'))->toBe('totp')
        ->and($read->json('available_methods'))->toBe(['totp'])
        ->and($read->json())->toHaveKey('expires_at')
        ->and($read->json())->toHaveKey('has_unused_recovery_codes')
        // totp no entrega nada: destination_masked no debe aparecer.
        ->and($read->json())->not->toHaveKey('destination_masked')
        ->and($read->json())->not->toHaveKey('session_id')
        ->and($read->json())->not->toHaveKey('code');

    expect($read->headers->get('Cache-Control'))->toContain('no-store');

    $raw = json_encode($read->json());
    expect($raw)->not->toContain('token');
});

// CA-AUTH-238, RN-AUTH-53
test('CA-AUTH-238: GET /auth/mfa-challenges desde otra sesión, o sin desafío vivo, o ya consumido, responde 410 con cuerpo idéntico, nunca 401', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-238', ['email' => 'totp-238@example.com']);
    $secret = createConfirmedTotpFactor($tenant, $user);

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, fakeGoogleClaims([
        'email' => 'totp-238@example.com', 'email_verified' => '1',
    ]));
    $ownCookie = sessionCookieValue($callback);

    // Caso 1: sin desafío vivo en absoluto (sesión anónima nueva).
    resetSessionState();
    $anon = test()->getJson(coreApiUrl($tenant->slug, '/auth/csrf-cookie'))->assertNoContent();
    $noChallenge = withSessionCookie(sessionCookieValue($anon))
        ->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))
        ->assertStatus(410);

    // Caso 2: aislamiento entre sesiones — RN-AUTH-53, "nunca el desafío
    // ajeno". Un segundo usuario, con su propio factor y su propio
    // desafío vivo (email, distinto del totp del primero): la sesión
    // anónima del primer usuario (sin desafío propio ya, tras el caso 1
    // reutiliza otra anónima limpia) no puede leer el desafío del
    // segundo, y el segundo sigue viendo el suyo sin alteración.
    $otherUser = app(TenantContext::class)->runFor($tenant->id, function (): User {
        $person = Person::factory()->create();

        return User::factory()->for($person)->create([
            'email' => 'otro-238@example.com',
            'password' => 'Cl4v3-Correcta-2026!',
            'status' => UserStatus::Activo,
        ]);
    });
    createConfirmedTotpFactor($tenant, $otherUser, preferred: true);
    $otherChallenge = openMfaChallengeFor($tenant->slug, $otherUser->email, 'Cl4v3-Correcta-2026!');
    $otherCookie = sessionCookieValue($otherChallenge);

    resetSessionState();
    $freshAnon = test()->getJson(coreApiUrl($tenant->slug, '/auth/csrf-cookie'))->assertNoContent();
    $fromOtherSession = withSessionCookie(sessionCookieValue($freshAnon))
        ->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))
        ->assertStatus(410);

    // El segundo usuario sigue leyendo el suyo con normalidad — la
    // lectura ajena de arriba no lo tocó.
    withSessionCookie($otherCookie)
        ->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))
        ->assertOk()
        ->assertJson(['method' => 'totp']);

    // Caso 3: el desafío del primer usuario, ya consumido.
    withSessionCookie($ownCookie)
        ->postJson(coreApiUrl($tenant->slug, '/auth/mfa-verifications'), ['code' => currentTotpCode($secret)])
        ->assertOk();
    $consumed = withSessionCookie($ownCookie)
        ->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))
        ->assertStatus(410);

    $strip = fn (array $body) => collect($body)->except('request_id')->all();
    expect($strip($noChallenge->json()))->toBe($strip($fromOtherSession->json()))
        ->and($strip($noChallenge->json()))->toBe($strip($consumed->json()));

    expect($noChallenge->status())->not->toBe(401)
        ->and($fromOtherSession->status())->not->toBe(401)
        ->and($consumed->status())->not->toBe(401);
});

// CA-AUTH-239, RN-AUTH-54
test('CA-AUTH-239: diez lecturas seguidas no generan código, no encolan correo y no mueven attempts/deliveries/expires_at', function (): void {
    Queue::fake();
    [$tenant, $user] = provisionActiveUser('goog-239', ['email' => 'email-239@example.com']);
    enableEmailMfaMethod($tenant);
    createConfirmedEmailFactor($tenant, $user);

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, fakeGoogleClaims([
        'email' => 'email-239@example.com', 'email_verified' => '1',
    ]));
    expect(oauthCallbackResultCode($callback))->toBe('segundo_factor');

    Queue::assertPushed(SendMfaChallengeCodeEmail::class, 1);

    $cookie = sessionCookieValue($callback);

    [$before, $expiresBefore] = app(TenantContext::class)->runFor($tenant->id, function () use ($user): array {
        $challenge = MfaChallenge::query()->where('user_id', $user->id)->whereNull('consumed_at')->first();

        return [$challenge->only(['attempts', 'deliveries', 'code_hash']), $challenge->expires_at->toISOString()];
    });

    for ($i = 0; $i < 10; $i++) {
        withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/auth/mfa-challenges'))->assertOk();
    }

    app(TenantContext::class)->runFor($tenant->id, function () use ($user, $before, $expiresBefore): void {
        $challenge = MfaChallenge::query()->where('user_id', $user->id)->whereNull('consumed_at')->first();

        expect($challenge->only(['attempts', 'deliveries', 'code_hash']))->toBe($before);
        expect($challenge->expires_at->toISOString())->toBe($expiresBefore);
    });

    // Ningún correo adicional encolado por las diez lecturas.
    Queue::assertPushed(SendMfaChallengeCodeEmail::class, 1);
});

// CA-AUTH-218
test('CA-AUTH-218: obligado con gracia vencida y sin factor obtiene sesión restringida, y vincular responde 403', function (): void {
    [$tenant, $user] = provisionActiveUser('goog-218', ['email' => 'muro-218@example.com']);

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        $role = Role::create(['code' => 'rol-218', 'name' => 'Rol 218', 'is_system' => false, 'mfa_required' => true]);
        $user->roles()->attach($role->id);

        UserMfaObligation::create([
            'user_id' => $user->id,
            'obligated_since' => now()->subDays(10),
            'grace_deadline_at' => now()->subDay(),
            'trigger' => 'rol_asignado',
        ]);
    });

    $cookie = loginWithFakeGoogleForRestricted($tenant->slug, fakeGoogleClaims([
        'email' => 'muro-218@example.com', 'email_verified' => '1',
    ]));

    $blocked = withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/auth/sessions'))->assertStatus(403);
    expect($blocked->json('type'))->toBe('urn:pge:error:mfa-enrollment-required');

    $link = withSessionCookie($cookie)
        ->postJson(coreApiUrl($tenant->slug, '/auth/oauth-authorizations'), ['provider' => 'google', 'intent' => 'link']);
    expect($link->json('type'))->toBe('urn:pge:error:mfa-enrollment-required');
});

/**
 * Variante de `loginWithFakeGoogleFor()` para el caso `alta_mfa_requerida`:
 * el login sí completa (sesión restringida), así que espera ese código en
 * vez de `null`.
 */
function loginWithFakeGoogleForRestricted(string $slug, array $claims): string
{
    [$authorizationUrl, $beginCookie] = beginFakeGoogleFlow($slug);
    $callback = completeFakeGoogleFlow($authorizationUrl, $beginCookie, $claims);

    expect(oauthCallbackResultCode($callback))->toBe('alta_mfa_requerida');

    return sessionCookieValue($callback);
}

// CA-AUTH-219, RN-AUTH-23
test('CA-AUTH-219: un usuario pendiente con correo verificado en Google no entra y no crea vínculo', function (): void {
    [$tenant, $user] = provisionActiveUser('goog-219', [
        'email' => 'pendiente-219@example.com', 'status' => UserStatus::Pendiente,
    ]);

    [$url, $cookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $cookie, fakeGoogleClaims([
        'email' => 'pendiente-219@example.com', 'email_verified' => '1',
    ]));

    expect(oauthCallbackResultCode($callback))->toBe('acceso_denegado');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(UserIdentity::query()->count())->toBe(0);
    });
});

// CA-AUTH-220
test('CA-AUTH-220: un usuario inactivo obtiene la misma salida genérica', function (): void {
    [$tenant] = provisionActiveUser('goog-220', [
        'email' => 'inactivo-220@example.com', 'status' => UserStatus::Inactivo,
    ]);

    [$url, $cookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $cookie, fakeGoogleClaims([
        'email' => 'inactivo-220@example.com', 'email_verified' => '1',
    ]));

    expect(oauthCallbackResultCode($callback))->toBe('acceso_denegado');
});

// CA-AUTH-221, §E.6
test('CA-AUTH-221: un bloqueo vivo impide también entrar con Google', function (): void {
    [$tenant, $user] = provisionActiveUser('goog-221', ['email' => 'bloqueado-221@example.com']);

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        AccountLockout::create([
            'email' => $user->email,
            'user_id' => $user->id,
            'locked_at' => now(),
            'unlock_token_hash' => hash('sha256', 'x'),
            'unlock_token_expires_at' => now()->addHours(24),
            'failed_count' => 5,
        ]);
    });

    [$url, $cookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $cookie, fakeGoogleClaims([
        'email' => 'bloqueado-221@example.com', 'email_verified' => '1',
    ]));

    expect(oauthCallbackResultCode($callback))->toBe('cuenta_bloqueada');
});

// CA-AUTH-229, RN-AUTH-95
test('CA-AUTH-229: user_identities no tiene columna de access_token ni de refresh_token', function (): void {
    $columns = DB::connection('pgsql')->select(
        "select column_name from information_schema.columns where table_name = 'user_identities'"
    );
    $names = array_map(fn ($row) => $row->column_name, $columns);

    expect($names)->not->toContain('access_token')
        ->and($names)->not->toContain('refresh_token')
        ->and($names)->not->toContain('id_token');
});

// CA-AUTH-231, RN-AUTH-35
test('CA-AUTH-231: ninguna de las seis rutas de 1.4 lleva el middleware module-enabled', function (): void {
    $routeNames = [
        'auth.identity-providers.index',
        'auth.oauth-authorizations.store',
        'auth.oauth.google.callback',
        'auth.mfa-challenges.show',
        'auth.identities.index',
        'auth.identities.destroy',
    ];

    foreach ($routeNames as $name) {
        $route = app('router')->getRoutes()->getByName($name);
        expect($route)->not->toBeNull();
        expect($route->gatherMiddleware())->not->toContain('module-enabled');
    }
});

// CA-AUTH-232, permisos.md §E.1. 1.4 no declaró ningún permiso nuevo
// (REQ-AUTH-002 es autoservicio puro) — el catálogo sigue siendo el que
// dejó 1.3b hasta que 1.4b (REQ-AUTH-004) lo amplía a once
// (CA-AUTH-305, `permisos.md §F.1`).
test('CA-AUTH-232: 1.4 no amplía el catálogo de permisos de auth respecto de 1.3b', function (): void {
    test()->artisan('platform:sync-registry')->run();

    $count = DB::connection('pgsql_platform')->table('permissions')->where('module_code', 'auth')->count();

    expect($count)->toBe(11);
});

// CA-AUTH-236, operacion.md §E.1, issue #140
test('CA-AUTH-236: con AUTH_OAUTH_DRIVER=none, el flujo responde 422/estado_no_valido pero /auth/identities sigue funcionando', function (): void {
    Queue::fake();
    [$tenant, $user, $password] = provisionActiveUser('goog-236', ['email' => 'none-236@example.com']);

    // Vínculo previo creado con el proveedor simulado, ANTES de apagarlo.
    $cookie = loginWithFakeGoogleFor($tenant->slug, fakeGoogleClaims([
        'email' => 'none-236@example.com', 'email_verified' => '1',
    ]));

    config(['auth-local.oauth.driver' => 'none']);

    test()->postJson(coreApiUrl($tenant->slug, '/auth/oauth-authorizations'), ['provider' => 'google', 'intent' => 'login'])
        ->assertStatus(422);

    [, $anonCookie] = [null, sessionCookieValue(test()->getJson(coreApiUrl($tenant->slug, '/auth/csrf-cookie'))->assertNoContent())];
    $callback = withSessionCookie($anonCookie)
        ->get(coreApiUrl($tenant->slug, '/auth/oauth/google/callback?code=x&state=y'))
        ->assertRedirect();
    expect(oauthCallbackResultCode($callback))->toBe('estado_no_valido');

    $list = withSessionCookie($cookie)->getJson(coreApiUrl($tenant->slug, '/auth/identities'))->assertOk();
    expect($list->json('meta.total'))->toBe(1);

    $publicId = $list->json('data.0.public_id');
    withSessionCookie($cookie)
        ->deleteJson(coreApiUrl($tenant->slug, "/auth/identities/{$publicId}"), ['current_password' => $password])
        ->assertNoContent();
});

test('REQ-AUTH-002/003: un vínculo pendiente de otra persona en el mismo navegador no se aplica a quien supera el segundo factor', function (): void {
    Queue::fake();
    [$tenant, $victim] = provisionActiveUser('goog-pend', ['email' => 'pend-a@example.com']);
    createConfirmedTotpFactor($tenant, $victim);

    [$url, $beginCookie] = beginFakeGoogleFlow($tenant->slug);
    $callback = completeFakeGoogleFlow($url, $beginCookie, fakeGoogleClaims([
        'sub' => 'sub-pend-a', 'email' => 'pend-a@example.com', 'email_verified' => '1',
    ]));
    expect(oauthCallbackResultCode($callback))->toBe('segundo_factor');

    // Otra persona, sin cerrar el navegador, entra con contraseña y supera su segundo factor.
    resetSessionState();
    $password = 'Cl4v3-Correcta-2026!';
    $second = app(TenantContext::class)->runFor($tenant->id, fn () => User::factory()->for(Person::factory()->create())->create([
        'email' => 'pend-b@example.com', 'password' => TestPasswordHash::of($password), 'status' => UserStatus::Activo,
    ]));
    $secret = createConfirmedTotpFactor($tenant, $second);

    $login = withSessionCookie(sessionCookieValue($callback))
        ->postJson(coreApiUrl($tenant->slug, '/auth/session'), ['email' => 'pend-b@example.com', 'password' => $password]);
    $login->assertStatus(202);

    withSessionCookie(sessionCookieValue($login))
        ->postJson(coreApiUrl($tenant->slug, '/auth/mfa-verifications'), ['code' => currentTotpCode($secret)])
        ->assertOk();

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        expect(UserIdentity::query()->count())->toBe(0);
    });
});

// Issue #141: en desarrollo la SPA y la API no comparten origen (ADR-030).
test('REQ-AUTH-002: con AUTH_SPA_DEV_PORT el callback redirige a la SPA del mismo host; fuera de local/testing sigue relativo (#141)', function (): void {
    [$tenant] = provisionActiveUser('goog-141');
    $callback = fn () => test()->get(coreApiUrl($tenant->slug, '/auth/oauth/google/callback?code=x&state=y'));
    $path = '/entrar/google?resultado=estado_no_valido';
    $host = parse_url(coreApiUrl($tenant->slug, '/'), PHP_URL_HOST);

    expect($callback()->headers->get('Location'))->toEndWith($path)->not->toContain(':5173');

    config(['auth-local.spa_dev_port' => 5173]);
    expect($callback()->headers->get('Location'))->toBe("http://{$host}:5173{$path}");

    app()->detectEnvironment(fn () => 'production');

    try {
        expect($callback()->headers->get('Location'))->not->toContain(':5173');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});
