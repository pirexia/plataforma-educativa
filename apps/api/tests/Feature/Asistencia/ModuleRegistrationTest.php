<?php

use App\Modules\Asistencia\Infrastructure\AsistenciaServiceProvider;
use App\Support\Modules\ModuleServiceProviderDiscovery;

// ADR-056 §3.5 (generado por `php artisan make:module`), AR-03, ADR-034 §5:
// el módulo Asistencia se descubre solo y declara su código; no es esencial.

test('AR-03 ADR-056: el ServiceProvider de Asistencia se descubre sin registro a mano', function (): void {
    expect(ModuleServiceProviderDiscovery::discover(app_path('Modules')))->toContain(AsistenciaServiceProvider::class);
});

test('ADR-034 §5 ADR-056: el descriptor de Asistencia declara su código, la clave de nombre y no es esencial', function (): void {
    $descriptor = (new AsistenciaServiceProvider(app()))->moduleDescriptor();

    expect($descriptor['code'])->toBe('asistencia')
        ->and($descriptor['name_key'])->toBe('modules.asistencia')
        ->and($descriptor['essential'])->toBeFalse()
        ->and($descriptor['depends_on'])->toBe(['curso', 'acad', 'alum', 'fam_unit']);
});
