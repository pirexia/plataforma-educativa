<?php

use App\Modules\Auth\Domain\LoginMethod;
use App\Modules\Auth\Domain\SessionLoginMethod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// REQ-CALIF-002 (1.17-b1), boletines-1.17-b.md §5 [DERIVADA 2026-12-28], ADR-082 §4.5, INV-015: la sesión conserva la
// vía con la que se abrió y la expone por `Auth\Domain\SessionLoginMethod`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

test('REQ-CALIF-002 ADR-082 §4.5: el login local deja la vía en la sesión y el contrato la devuelve', function (): void {
    [$tenant, $user, $password] = provisionActiveUser('sess-method');

    test()->postJson(coreApiUrl($tenant->slug, '/auth/session'), ['email' => $user->email, 'password' => $password])
        ->assertOk()
        ->assertSessionHas(SessionLoginMethod::SESSION_KEY, 'local');

    request()->setLaravelSession(app('session.store'));

    expect(app(SessionLoginMethod::class)->current())->toBe(LoginMethod::Local);
});

test('REQ-CALIF-002 [DERIVADA 2026-12-28]: una sesión sin la vía guardada, o con un valor desconocido, devuelve null', function (): void {
    request()->setLaravelSession(app('session.store'));
    expect(app(SessionLoginMethod::class)->current())->toBeNull();

    request()->session()->put(SessionLoginMethod::SESSION_KEY, 'otra');
    expect(app(SessionLoginMethod::class)->current())->toBeNull();
});
