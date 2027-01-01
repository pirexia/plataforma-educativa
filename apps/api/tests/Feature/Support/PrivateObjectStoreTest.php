<?php

use App\Support\Files\ForeignObjectKeyException;
use App\Support\Files\PrivateObjectStore;
use App\Support\Files\TenantObjectPrefix;
use App\Support\Files\TenantObjectStore;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextMissing;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// ADR-068 §5.3, CA-068-02, INV-001: PrivateObjectStore pone y comprueba el prefijo del centro en curso.

beforeEach(function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'files.disk' => null]);
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-068-02: la clave lleva el prefijo del centro en curso, un ULID y la extensión, y nunca datos de la persona', function (): void {
    app(TenantContext::class)->enter($this->a->id);

    $key = app(PrivateObjectStore::class)->put('fam-unit/pickup-photos', 'bytes', 'jpg');

    expect($key)->toMatch('#^tenants/'.$this->a->public_id.'/fam-unit/pickup-photos/[0-9A-HJKMNP-TV-Z]{26}\.jpg$#')
        ->and(Storage::disk('local')->get($key))->toBe('bytes');
});

test('CA-068-02: con el centro A, firmar, leer, comprobar o borrar una clave del prefijo de B lanza, y el objeto de B sigue ahí', function (): void {
    app(TenantContext::class)->enter($this->b->id);
    $foreign = app(PrivateObjectStore::class)->put('fam-unit/pickup-photos', 'de-b', 'png');

    app(TenantContext::class)->leave();
    app(TenantContext::class)->enter($this->a->id);
    $store = app(PrivateObjectStore::class);

    expect(fn () => $store->temporaryUrl($foreign, now()->addMinutes(5)))->toThrow(ForeignObjectKeyException::class)
        ->and(fn () => $store->delete($foreign))->toThrow(ForeignObjectKeyException::class)
        ->and(fn () => $store->get($foreign))->toThrow(ForeignObjectKeyException::class)
        ->and(fn () => $store->exists($foreign))->toThrow(ForeignObjectKeyException::class)
        ->and(Storage::disk('local')->exists($foreign))->toBeTrue();

    // Ni siquiera el propio prefijo sin objeto, ni un recorrido «..» que salga del prefijo.
    $own = "tenants/{$this->a->public_id}/";
    expect(fn () => $store->delete($own))->toThrow(ForeignObjectKeyException::class)
        ->and(fn () => $store->delete("{$own}../{$this->b->public_id}/x.png"))->toThrow(ForeignObjectKeyException::class);
});

test('CA-068-02: firma y borra las propias, y un área o una extensión no válidas lanzan', function (): void {
    app(TenantContext::class)->enter($this->a->id);
    $store = app(PrivateObjectStore::class);
    $key = $store->put('fam-unit/pickup-photos', 'x', 'webp');

    expect($store->exists($key))->toBeTrue()
        ->and($store->temporaryUrl($key, now()->addMinutes(5)))->toBeString()->toContain(basename($key))
        ->and($store->keysIn('fam-unit/pickup-photos'))->toBe([$key]);

    $store->delete($key);
    expect($store->exists($key))->toBeFalse();

    expect(fn () => $store->put('../otro', 'x', 'jpg'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $store->put('Fam Unit', 'x', 'jpg'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $store->put('fam-unit', 'x', '../jpg'))->toThrow(InvalidArgumentException::class);
});

test('INV-001: sin centro en curso no se escribe', function (): void {
    expect(fn () => app(PrivateObjectStore::class)->put('fam-unit/pickup-photos', 'x', 'jpg'))->toThrow(TenantContextMissing::class);
});

test('ADR-068 §5.3 ADR-013 (ajuste del 2026-11-02): un disco local es un error (fallo en cerrado) en production y staging en escribir, firmar, leer, borrar y listar; en local y testing es válido; un disco S3 vale siempre', function (): void {
    app(TenantContext::class)->enter($this->a->id);
    $store = app(PrivateObjectStore::class);
    $key = $store->put('fam-unit/pickup-photos', 'x', 'jpg');
    $original = app()->environment();

    try {
        foreach (['production', 'staging'] as $environment) {
            app()['env'] = $environment;

            expect(fn () => $store->put('fam-unit/pickup-photos', 'x', 'jpg'))->toThrow(RuntimeException::class, 'disco local')
                ->and(fn () => $store->temporaryUrl($key, now()->addMinutes(5)))->toThrow(RuntimeException::class, 'disco local')
                ->and(fn () => $store->get($key))->toThrow(RuntimeException::class, 'disco local')
                ->and(fn () => $store->delete($key))->toThrow(RuntimeException::class, 'disco local')
                ->and(fn () => $store->keysIn('fam-unit/pickup-photos'))->toThrow(RuntimeException::class, 'disco local');
        }

        foreach (['local', 'testing'] as $environment) {
            app()['env'] = $environment;

            expect($store->get($key))->toBe('x')
                ->and($store->keysIn('fam-unit/pickup-photos'))->toContain($key);
        }

        // Un disco S3 no se rechaza en ningún entorno (la comprobación es por controlador): se configura uno cualquiera de ese tipo.
        config(['filesystems.disks.s3_probe' => ['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'b', 'endpoint' => 'http://127.0.0.1:1', 'use_path_style_endpoint' => true], 'files.disk' => 's3_probe']);

        foreach (['production', 'staging', 'local', 'testing'] as $environment) {
            app()['env'] = $environment;

            expect($store->temporaryUrl($key, now()->addMinutes(5)))->toStartWith('http://127.0.0.1:1/b/tenants/');
        }
    } finally {
        app()['env'] = $original;
    }
});

/** Las operaciones del contrato que reciben una clave (la lectura en flujo llega con `readStream`, tramo 2 de `S-2`). */
function keyOperations(TenantObjectStore $store, string $key): array
{
    return [
        'get' => fn () => $store->get($key),
        'exists' => fn () => $store->exists($key),
        'lastModified' => fn () => $store->lastModified($key),
        'temporaryUrl' => fn () => $store->temporaryUrl($key, now()->addMinutes(5)),
        'delete' => fn () => $store->delete($key),
    ];
}

test('CA-STO-01: el contenedor resuelve TenantObjectStore a PrivateObjectStore', function (): void {
    expect(app(TenantObjectStore::class))->toBeInstanceOf(PrivateObjectStore::class);
});

test('CA-STO-04 INV-001: sin centro en curso toda operación del contrato falla y el disco no recibe ninguna llamada', function (): void {
    // Un doble sin expectativas: cualquier llamada al disco haría fallar el test con otra excepción.
    Storage::set('local', Mockery::mock(Filesystem::class));
    $store = app(TenantObjectStore::class);
    $key = "tenants/{$this->a->public_id}/exports/x.csv";

    $operations = [
        'put' => fn () => $store->put('exports', 'x', 'csv'),
        'keysIn' => fn () => $store->keysIn('exports'),
        ...keyOperations($store, $key),
    ];

    foreach ($operations as $operation) {
        expect($operation)->toThrow(TenantContextMissing::class);
    }
});

test('CA-STO-05 INV-001: con el centro A, cada operación con una clave de B, con «..» o con el prefijo solo lanza y el objeto de B sigue intacto', function (): void {
    app(TenantContext::class)->enter($this->b->id);
    $foreign = app(TenantObjectStore::class)->put('exports', 'de-b', 'csv');

    app(TenantContext::class)->leave();
    app(TenantContext::class)->enter($this->a->id);
    $own = "tenants/{$this->a->public_id}/";

    foreach ([$foreign, $own, "{$own}../{$this->b->public_id}/exports/x.csv"] as $key) {
        foreach (keyOperations(app(TenantObjectStore::class), $key) as $operation) {
            expect($operation)->toThrow(ForeignObjectKeyException::class);
        }
    }

    expect(Storage::disk('local')->get($foreign))->toBe('de-b');
});

test('CA-STO-07 INV-001: listar un área solo devuelve las claves del centro en curso', function (): void {
    app(TenantContext::class)->enter($this->b->id);
    app(TenantObjectStore::class)->put('branding/logo', 'de-b', 'png');

    app(TenantContext::class)->leave();
    app(TenantContext::class)->enter($this->a->id);
    $own = app(TenantObjectStore::class)->put('branding/logo', 'de-a', 'png');

    expect(app(TenantObjectStore::class)->keysIn('branding/logo'))->toBe([$own])
        ->and($own)->toStartWith(TenantObjectPrefix::for($this->a->public_id));
});

test('CA-STO-11 RN-STO-06: las claves con los formatos anteriores a S-2 se leen, se firman y se borran sin migrar datos', function (): void {
    $prefix = "tenants/{$this->a->public_id}/";
    $ulid = (string) Str::ulid();
    $keys = [
        "{$prefix}exports/{$ulid}.csv",
        "{$prefix}branding/logo/{$ulid}.svg",
        "{$prefix}branding/favicon/{$ulid}.ico",
        "{$prefix}branding/login-background/{$ulid}.jpg",
        "{$prefix}imports/{$ulid}/source.csv",
        "{$prefix}imports/{$ulid}/report.csv",
    ];

    app(TenantContext::class)->enter($this->a->id);
    $store = app(TenantObjectStore::class);

    foreach ($keys as $key) {
        // Como lo escribía el código anterior: directamente en el disco.
        Storage::disk('local')->put($key, 'antiguo');

        expect($store->get($key))->toBe('antiguo')
            ->and($store->temporaryUrl($key, now()->addMinutes(5)))->toContain(basename($key));

        $store->delete($key);

        Storage::disk('local')->assertMissing($key);
    }
});

test('RN-STO-09: el prefijo de centro se compone en un único punto y no admite un public_id vacío', function (): void {
    expect(TenantObjectPrefix::for($this->a->public_id))->toBe("tenants/{$this->a->public_id}/")
        ->and(fn () => TenantObjectPrefix::for(''))->toThrow(InvalidArgumentException::class);
});
