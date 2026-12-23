<?php

use App\Http\Middleware\RequireIdempotencyKey;
use App\Models\IdempotencyKey;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

// ADR-038 §8, #935
test('ADR-038: una respuesta 5xx no se guarda y el reintento con la misma clave vuelve a ejecutarse', function (): void {
    [$tenant] = provisionCoreTenant('idem-5xx');

    app(TenantContext::class)->runFor($tenant->id, function (): void {
        $key = (string) Str::ulid();
        $request = Request::create('/x', 'POST');
        $request->headers->set('Idempotency-Key', $key);
        $middleware = new RequireIdempotencyKey;

        $first = $middleware->handle($request, fn () => response()->json(['title' => 'x'], 503), 'test.fallo');
        expect($first->getStatusCode())->toBe(503);
        expect(IdempotencyKey::query()->where('idempotency_key', $key)->exists())->toBeFalse();

        $second = $middleware->handle($request, fn () => response()->json(['ok' => true], 201), 'test.fallo');
        expect($second->getStatusCode())->toBe(201);
        expect($second->headers->has('Idempotency-Replayed'))->toBeFalse();
    });
});
