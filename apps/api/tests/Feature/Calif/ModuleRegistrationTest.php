<?php

use App\Modules\Calif\Infrastructure\CalifServiceProvider;
use App\Support\Modules\ModuleServiceProviderDiscovery;

// ADR-056 §3.5 (generado por `php artisan make:module`), AR-03, ADR-034 §5:
// el módulo Calif se descubre solo y declara su código; no es esencial.

test('AR-03 ADR-056: el ServiceProvider de Calif se descubre sin registro a mano', function (): void {
    expect(ModuleServiceProviderDiscovery::discover(app_path('Modules')))->toContain(CalifServiceProvider::class);
});

test('ADR-034 §5 ADR-056: el descriptor de Calif declara su código, la clave de nombre y no es esencial', function (): void {
    $descriptor = (new CalifServiceProvider(app()))->moduleDescriptor();

    expect($descriptor['code'])->toBe('calif')
        ->and($descriptor['name_key'])->toBe('modules.calif')
        ->and($descriptor['essential'])->toBeFalse()
        ->and($descriptor['depends_on'])->toBe(['curso', 'acad', 'alum']);
});

test('REQ-CALIF-001 permisos.md §2 ADR-044: calif declara los permisos de 1.16-a, 1.16-b y 1.17-a con sus ámbitos, sin categoría especial y con su etiqueta traducida', function (): void {
    $permissions = (new CalifServiceProvider(app()))->declaredPermissions();

    expect(array_column($permissions, 'applicable_scopes', 'code'))->toBe([
        'configuracion_evaluacion.leer' => ['todos'],
        'configuracion_evaluacion.crear' => ['todos'],
        'configuracion_evaluacion.actualizar' => ['todos'],
        'configuracion_evaluacion.eliminar' => ['todos'],
        'evaluacion.leer' => ['todos', 'grupo', 'clase'],
        'evaluacion.crear' => ['todos'],
        'evaluacion.aprobar' => ['todos', 'grupo'],
        'evaluacion.publicar' => ['todos'],
        'calificacion.leer' => ['todos', 'grupo', 'clase', 'unidad_familiar'],
        'calificacion.actualizar' => ['todos', 'clase'],
        'evaluacion_competencias.leer' => ['todos', 'grupo', 'unidad_familiar'],
        'evaluacion_competencias.actualizar' => ['todos', 'grupo'],
        'boletin.leer' => ['todos', 'grupo', 'unidad_familiar'],
        'boletin.crear' => ['todos', 'grupo'],
        'boletin.firmar' => ['todos', 'grupo'],
    ]);

    foreach ($permissions as $permission) {
        expect($permission['is_special_category'])->toBeFalse()
            ->and(trans()->has($permission['resource_label_key']))->toBeTrue($permission['resource_label_key']);
    }
});
