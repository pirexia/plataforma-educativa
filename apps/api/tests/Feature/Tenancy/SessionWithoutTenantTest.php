<?php

use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ADR-014, ADR-033 §2, INV-001 (issue #1075): una cookie de sesión iniciada no convierte en 500 la respuesta de un centro
// que no existe o que no está activo.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    DB::table('sessions')->delete();
    Cache::flush();
});

test('INV-001: con sesión abierta, un centro inexistente responde 404 y uno suspendido 503, nunca 500 (issue #1075)', function (): void {
    config(['session.driver' => 'database']);
    Tenant::factory()->create(['slug' => 'cerrado', 'status' => 'suspendido']);

    foreach (['no-existe' => 404, 'cerrado' => 503] as $slug => $status) {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id,
            'payload' => base64_encode((string) json_encode(['_token' => Str::random(40), Auth::guard('web')->getName() => 1])),
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->withCredentials()->withCookie(config('session.cookie'), $id)
            ->getJson('http://'.$slug.'.'.config('tenancy.base_domain').'/api/v1/me')
            ->assertStatus($status);
    }
});
