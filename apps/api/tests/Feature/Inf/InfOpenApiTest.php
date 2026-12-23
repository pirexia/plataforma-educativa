<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

// CLAUDE.md §10 («el endpoint está documentado en OpenAPI»), REQ-INF-001, api.md §2 y §11, INV-006, INV-015.

/** @return list<string> `VERBO /ruta` */
function infDocumentedOperations(): array
{
    $documented = [];

    foreach (Yaml::parseFile(base_path('openapi/paths/inf.yaml'))['paths'] as $uri => $item) {
        foreach (array_intersect(['get', 'post', 'patch', 'delete', 'put'], array_keys($item)) as $method) {
            $documented[] = strtoupper($method).' '.$uri;
        }
    }

    sort($documented);

    return $documented;
}

test('REQ-INF-001 api.md §1: toda ruta de inf está en OpenAPI, enlazada desde openapi.yaml, y solo ellas', function (): void {
    $root = Yaml::parseFile(base_path('openapi.yaml'));

    foreach (array_keys(Yaml::parseFile(base_path('openapi/paths/inf.yaml'))['paths']) as $uri) {
        expect($root['paths'])->toHaveKey($uri)
            ->and($root['paths'][$uri]['$ref'])->toStartWith('openapi/paths/inf.yaml#/paths/');
    }

    $registered = [];

    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'inf.')) {
            $registered[] = $route->methods()[0].' /'.$route->uri();
        }
    }

    sort($registered);

    expect($registered)->toBe(infDocumentedOperations())
        ->and($root['tags'])->toContain(['name' => 'Inf / Ciclo']);
});

test('REQ-INF-001 api.md §1: toda referencia $ref de inf.yaml resuelve, cada operación declara 401 y 403 y ningún esquema expone identificadores internos', function (): void {
    $components = Yaml::parseFile(base_path('openapi/components.yaml'));
    $document = Yaml::parseFile(base_path('openapi/paths/inf.yaml'));
    $refs = [];

    array_walk_recursive($document, static function ($value, $key) use (&$refs): void {
        if ($key === '$ref' && is_string($value)) {
            $refs[] = $value;
        }
    });

    foreach ($components['components']['schemas'] as $name => $schema) {
        if (str_starts_with($name, 'Inf')) {
            array_walk_recursive($schema, static function ($value, $key) use (&$refs): void {
                if ($key === '$ref' && is_string($value)) {
                    $refs[] = '../components.yaml'.$value;
                }
                expect((string) $key)->not->toMatch('/(^id$|(?<!public)_id$)/');
            });
        }
    }

    foreach (array_unique($refs) as $ref) {
        $node = $components;

        foreach (explode('/', substr($ref, strlen('../components.yaml#/'))) as $segment) {
            expect(is_array($node) && array_key_exists($segment, $node))->toBeTrue($ref);
            $node = $node[$segment];
        }
    }

    $ids = [];

    foreach ($document['paths'] as $item) {
        foreach (array_intersect(['get', 'post', 'patch', 'delete', 'put'], array_keys($item)) as $method) {
            $ids[] = $item[$method]['operationId'];

            expect($item[$method]['security'])->toBe([['SessionCookie' => []]])
                ->and($item[$method]['responses'])->toHaveKey('401')
                ->and($item[$method]['responses'])->toHaveKey('403');
        }
    }

    expect($ids)->toHaveCount(23)->and(array_unique($ids))->toHaveCount(23);
});
