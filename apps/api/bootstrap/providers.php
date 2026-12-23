<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\TenancyServiceProvider;
use App\Support\Modules\ModuleServiceProviderDiscovery;

// REQ-SEED `RN-SEED-04`, `CA-SEED-007`: el generador de datos sintéticos vive en `tests/Support`, que la imagen de
// producción no contiene. Se registra solo si la clase existe (entornos con dependencias de desarrollo).
$seedProvider = 'Tests\Support\Seed\SeedServiceProvider';

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
    AuditServiceProvider::class,
    AuthorizationServiceProvider::class,
    ...ModuleServiceProviderDiscovery::discover(app_path('Modules')),
    ...(class_exists($seedProvider) ? [$seedProvider] : []),
];
