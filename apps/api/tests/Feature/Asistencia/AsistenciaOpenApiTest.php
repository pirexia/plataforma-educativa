<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

// CLAUDE.md §10 («el endpoint está documentado en OpenAPI»), REQ-ACAD/asistencia.md §6, INV-006, INV-015, CA-ACAD-174.
// Los seis endpoints de 1.13-a2 documentados, y solo ellos; sus referencias resuelven; el contrato describe lo que la API hace.

/** @return list<string> `VERBO /ruta` */
function asistenciaDocumentedOperations(): array
{
    $documented = [];

    foreach (Yaml::parseFile(base_path('openapi/paths/asistencia.yaml'))['paths'] as $uri => $item) {
        foreach (array_intersect(['get', 'post', 'patch', 'delete', 'put'], array_keys($item)) as $method) {
            $documented[] = strtoupper($method).' '.$uri;
        }
    }

    sort($documented);

    return $documented;
}

test('REQ-ACAD-003 asistencia.md §6.1: los catorce endpoints de 1.13-a2 y 1.13-b están documentados en OpenAPI, enlazados desde openapi.yaml, y solo ellos', function (): void {
    $root = Yaml::parseFile(base_path('openapi.yaml'));

    foreach (array_keys(Yaml::parseFile(base_path('openapi/paths/asistencia.yaml'))['paths']) as $uri) {
        expect($root['paths'])->toHaveKey($uri)
            ->and($root['paths'][$uri]['$ref'])->toStartWith('openapi/paths/asistencia.yaml#/paths/');
    }

    $registered = [];

    foreach (Route::getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'asistencia.')) {
            $registered[] = $route->methods()[0].' /'.$route->uri();
        }
    }

    sort($registered);

    expect(asistenciaDocumentedOperations())->toHaveCount(14)->and($registered)->toBe(asistenciaDocumentedOperations())
        ->and($root['tags'])->toContain(['name' => 'Asistencia / Pase de lista']);
});

test('REQ-ACAD-003 asistencia.md §6: toda referencia $ref de asistencia.yaml resuelve y cada operación tiene identificador, etiqueta, cookie de sesión y las respuestas 401 y 403', function (): void {
    $components = Yaml::parseFile(base_path('openapi/components.yaml'));
    $document = Yaml::parseFile(base_path('openapi/paths/asistencia.yaml'));
    $refs = [];

    array_walk_recursive($document, static function ($value, $key) use (&$refs): void {
        if ($key === '$ref' && is_string($value)) {
            $refs[] = $value;
        }
    });

    // Y las de los esquemas nuevos de `components.yaml`.
    foreach ($components['components']['schemas'] as $name => $schema) {
        if (str_starts_with($name, 'Attendance')) {
            array_walk_recursive($schema, static function ($value, $key) use (&$refs): void {
                if ($key === '$ref' && is_string($value)) {
                    $refs[] = '../components.yaml'.$value;
                }
            });
        }
    }

    expect(count($refs))->toBeGreaterThan(15);

    foreach (array_unique($refs) as $ref) {
        expect($ref)->toStartWith('../components.yaml#/');
        $node = $components;

        foreach (explode('/', substr($ref, strlen('../components.yaml#/'))) as $segment) {
            expect(is_array($node) && array_key_exists($segment, $node))->toBeTrue($ref);
            $node = $node[$segment];
        }
    }

    $ids = [];

    foreach ($document['paths'] as $item) {
        foreach (array_intersect(['get', 'post', 'patch', 'delete', 'put'], array_keys($item)) as $method) {
            $operation = $item[$method];
            $ids[] = $operation['operationId'];

            expect($operation['tags'][0])->toStartWith('Asistencia / ')
                ->and($operation['security'])->toBe([['SessionCookie' => []]])
                ->and($operation['responses'])->toHaveKey('401')
                ->and($operation['responses'])->toHaveKey('403');
        }
    }

    expect(count($ids))->toBe(count(array_unique($ids)));
});

test('REQ-ACAD-003 RN-ACAD-169 RN-ACAD-162: Idempotency-Key obligatoria en el alta y la justificación y ningún esquema de asistencia declara identificadores internos', function (): void {
    $components = Yaml::parseFile(base_path('openapi/components.yaml'))['components'];
    $paths = Yaml::parseFile(base_path('openapi/paths/asistencia.yaml'))['paths'];

    expect($paths['/api/v1/attendance-rolls']['post']['parameters'])->toContain(['$ref' => '../components.yaml#/components/parameters/IdempotencyKeyHeader'])
        ->and($paths['/api/v1/attendance-rolls/{publicId}']['put'])->not->toHaveKey('parameters')
        ->and($paths['/api/v1/attendance-rolls/{publicId}']['put']['requestBody']['content']['application/json']['schema']['$ref'])->toEndWith('AttendanceRollUpdate');

    $keys = [];

    foreach ($components['schemas'] as $name => $schema) {
        if (str_starts_with($name, 'Attendance')) {
            array_walk_recursive($schema, static function ($value, $key) use (&$keys): void {
                $keys[] = (string) $key;
            });
        }
    }

    foreach (array_unique($keys) as $key) {
        expect($key)->not->toMatch('/(^id$|(?<!public)_id$|photo|document|birth|phone|email|address)/');
    }
});
