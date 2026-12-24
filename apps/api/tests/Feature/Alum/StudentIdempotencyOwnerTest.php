<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AlumTestHelpers as Alum;

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

// REQ-ALUM-001, ADR-038 §8, INV-008, #558
test('ADR-038 INV-008: otro usuario del centro con la misma clave y cuerpo no recibe la ficha guardada del menor', function (): void {
    [$tenant, $admin] = Alum::setup('alum-558');
    $clerk = Alum::userWith($tenant, $admin, 'otro', ['alumno.crear', 'alumno.leer']);
    $key = (string) Str::ulid();

    $first = Alum::create($tenant, $admin, key: $key)->assertCreated();
    resetSessionState();
    $second = Alum::create($tenant, $clerk, key: $key)->assertCreated();

    expect($second->headers->has('Idempotency-Replayed'))->toBeFalse()
        ->and($second->json('public_id'))->not->toBe($first->json('public_id'));
});

test('CLAUDE.md §9: un registro sin acotar por usuario, anterior al despliegue, se reproduce solo a quien lo creó', function (): void {
    [$tenant, $admin] = Alum::setup('alum-558-old');
    $clerk = Alum::userWith($tenant, $admin, 'otro', ['alumno.crear', 'alumno.leer']);
    $key = (string) Str::ulid();
    $first = Alum::create($tenant, $admin, key: $key)->assertCreated();
    app(TenantContext::class)->runFor($tenant->id, fn () => DB::table('idempotency_keys')->where('idempotency_key', $key)->update(['endpoint' => 'alum.students.store']));

    resetSessionState();
    $own = Alum::create($tenant, $admin, key: $key)->assertCreated();
    expect($own->headers->get('Idempotency-Replayed'))->toBe('true')->and($own->json('public_id'))->toBe($first->json('public_id'));

    resetSessionState();
    expect(Alum::create($tenant, $clerk, key: $key)->assertCreated()->headers->has('Idempotency-Replayed'))->toBeFalse();
});
