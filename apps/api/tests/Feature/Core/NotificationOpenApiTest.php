<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

// CLAUDE.md §10, REQ-CORE-007, REQ-COM api.md §1.1 y §7, INV-006, INV-015.

test('REQ-CORE-007: cada ruta de avisos está en OpenAPI, enlazada desde openapi.yaml, con todas sus referencias resolubles', function (): void {
    $root = Yaml::parseFile(base_path('openapi.yaml'));
    $paths = Yaml::parseFile(base_path('openapi/paths/core.yaml'))['paths'];
    $components = Yaml::parseFile(base_path('openapi/components.yaml'));
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! str_contains($route->uri(), 'notification')) {
            continue;
        }

        $uri = '/'.$route->uri();
        $method = strtolower($route->methods()[0]);

        expect($root['paths'])->toHaveKey($uri)
            ->and($root['paths'][$uri]['$ref'])->toBe('openapi/paths/core.yaml#/paths/'.str_replace('/', '~1', $uri))
            ->and($paths[$uri])->toHaveKey($method);

        array_walk_recursive($paths[$uri], function (mixed $value, mixed $key) use ($components): void {
            if ($key === '$ref') {
                $pointer = str_replace('/', '.', (string) strstr((string) $value, '#/'));
                expect(data_get($components, substr($pointer, 2)))->not->toBeNull("referencia sin resolver: {$value}");
            }
        });
        $checked++;
    }

    expect($checked)->toBe(10);
});
