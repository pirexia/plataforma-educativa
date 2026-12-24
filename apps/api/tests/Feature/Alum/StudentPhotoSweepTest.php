<?php

use App\Modules\Alum\Application\StudentPhotoService;
use App\Modules\Alum\Infrastructure\Jobs\PurgeOrphanStudentPhotos;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// REQ-ALUM-001, INV-008 (#606): barrido de fotografías de alumno sin fila viva, con plazo de gracia.

beforeEach(function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'files.disk' => null]);
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('REQ-ALUM-001 INV-008: el barrido borra el objeto huérfano pasado el plazo, conserva el joven y no toca el de otro centro', function (): void {
    [$a] = provisionCoreTenant('ph-sweep-a');
    [$b] = provisionCoreTenant('ph-sweep-b');
    $key = fn (object $t) => "tenants/{$t->public_id}/".StudentPhotoService::AREA.'/01JZZZZZZZZZZZZZZZZZZZZZZZ.jpg';
    Storage::disk('local')->put($key($a), 'a');
    Storage::disk('local')->put($key($b), 'b');

    $sweep = fn () => app(TenantContext::class)->runFor($a->id, function () use ($a): void {
        PurgeOrphanStudentPhotos::dispatch($a->id);
    });

    $sweep();
    expect(Storage::disk('local')->exists($key($a)))->toBeTrue();

    // Relativo al instante real de escritura (`lastModified()`).
    test()->travelTo(CarbonImmutable::createFromTimestamp(time())->addDays(8));
    $sweep();
    expect(Storage::disk('local')->exists($key($a)))->toBeFalse()->and(Storage::disk('local')->exists($key($b)))->toBeTrue();

    test()->artisan('alum:purge-orphan-photos')->assertSuccessful();
    expect(Storage::disk('local')->exists($key($b)))->toBeFalse();
});

test('INV-001: el barrido de fotografías de alumno se niega a correr con el contexto de otro centro', function (): void {
    [$a] = provisionCoreTenant('ph-ctx-a');
    [$b] = provisionCoreTenant('ph-ctx-b');

    expect(fn () => app(TenantContext::class)->runFor($b->id, fn () => app()->call([new PurgeOrphanStudentPhotos($a->id), 'handle'])))
        ->toThrow(LogicException::class);
});
