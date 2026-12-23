<?php

use App\Modules\Curso\Domain\AcademicYearStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\CursoTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a1), funcional.md §12.5: CA-INF-070 (aislamiento, INV-001), -071 (curso cerrado, RN-CURSO-33), -072
// (permisos, INV-002) y módulo no contratado (RMOD-009).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Las catorce rutas de `inf`: `[método, ruta, cuerpo, permiso]`.
 *
 * @param  array{year: string, level: string, group: string, rule: string}  $id
 * @return list<array{0: string, 1: string, 2: array<string, mixed>, 3: string}>
 */
function infRoutes(array $id): array
{
    $read = 'ciclo_infantil.leer';
    $write = 'ciclo_infantil.actualizar';

    return [
        ['GET', "/infant-cycle-levels?academic_year={$id['year']}", [], $read],
        ['POST', '/infant-cycle-levels', [], $write],
        ['GET', "/infant-cycle-levels/{$id['level']}", [], $read],
        ['PATCH', "/infant-cycle-levels/{$id['level']}", ['age_cutoff_date' => '2027-01-01'], $write],
        ['DELETE', "/infant-cycle-levels/{$id['level']}", [], $write],
        ['GET', "/infant-groups?academic_year={$id['year']}", [], $read],
        ['POST', '/infant-groups', [], $write],
        ['PATCH', "/infant-groups/{$id['group']}", ['age_band' => '0-1'], $write],
        ['DELETE', "/infant-groups/{$id['group']}", [], $write],
        ['GET', "/infant-ratio-rules?academic_year={$id['year']}", [], $read],
        ['POST', '/infant-ratio-rules', [], $write],
        ['PATCH', "/infant-ratio-rules/{$id['rule']}", ['max_students_per_group' => 3], $write],
        ['DELETE', "/infant-ratio-rules/{$id['rule']}", [], $write],
        ['GET', "/infant-ratio-status?academic_year={$id['year']}", [], $read],
        ['GET', "/infant-ratio-records?academic_year={$id['year']}", [], $read],
    ];
}

/** Mundo con una marca, un tramo y una regla. */
function infConfigured(string $slug): array
{
    $s = Inf::world($slug);
    $s['ids'] = ['year' => $s['year']->public_id, 'level' => Inf::mark($s), 'group' => Inf::band($s, $s['groupA']), 'rule' => Inf::rule($s, 8)];

    return $s;
}

test('CA-INF-072 INV-002: sin sesión 401; sin el permiso de la ruta 403; con solo leer no se escribe', function (): void {
    $s = infConfigured('inf-perms');
    $none = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'nada', ['estructura_academica.leer']);
    $reader = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'lector', ['ciclo_infantil.leer']);

    foreach (infRoutes($s['ids']) as [$method, $path, $body, $permission]) {
        resetSessionState();
        test()->json($method, coreApiUrl($s['tenant']->slug, $path), $body)->assertUnauthorized();
        Inf::send($s, $method, $path, $body, $none)->assertForbidden();

        $response = Inf::send($s, $method, $path, $body, $reader);
        $permission === 'ciclo_infantil.leer' ? $response->assertOk() : $response->assertForbidden();
    }
});

test('RMOD-009: con inf sin contratar, toda ruta responde 403 module-disabled', function (): void {
    $s = Inf::world('inf-off', contracted: false);
    $missing = '01ZZZZZZZZZZZZZZZZZZZZZZZZ';

    foreach (infRoutes(['year' => $s['year']->public_id, 'level' => $missing, 'group' => $missing, 'rule' => $missing]) as [$method, $path, $body]) {
        Inf::send($s, $method, $path, $body)->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
    }
});

test('CA-INF-070 INV-001: el centro B no lee, lista, cambia, borra ni referencia la configuración del centro A', function (): void {
    $a = infConfigured('inf-iso-a');
    $b = Inf::world('inf-iso-b');
    $before = Inf::send($a, 'GET', "/infant-ratio-status?academic_year={$a['ids']['year']}")->assertOk()->json();

    foreach (infRoutes($a['ids']) as [$method, $path, $body]) {
        if ($method === 'POST') {
            continue;
        }

        Inf::send($b, $method, $path, $body)->assertNotFound();
    }

    foreach (['infant-cycle-levels', 'infant-groups', 'infant-ratio-rules', 'infant-ratio-status'] as $resource) {
        Inf::send($b, 'GET', "/{$resource}?academic_year={$b['year']->public_id}")->assertOk()->assertJsonCount(0, 'data');
    }

    $own = ['academic_year' => $b['year']->public_id, 'education_level' => $b['levels']['INF'], 'age_cutoff_date' => '2026-12-31'];
    Inf::send($b, 'POST', '/infant-cycle-levels', ['education_level' => $a['levels']['INF2']] + $own)->assertStatus(422);
    Inf::send($b, 'POST', '/infant-cycle-levels', ['academic_year' => $a['ids']['year']] + $own)->assertStatus(422);
    Inf::send($b, 'POST', '/infant-groups', ['group' => $a['groupB'], 'age_band' => '1-2'])->assertStatus(422);
    Inf::send($b, 'POST', '/infant-ratio-rules', ['academic_year' => $a['ids']['year'], 'age_band' => '0-1', 'max_students_per_group' => 1, 'legal_reference' => 'x'])->assertStatus(422);

    expect(Inf::send($a, 'GET', "/infant-ratio-status?academic_year={$a['ids']['year']}")->assertOk()->json())->toBe($before);
});

test('CA-INF-071 RN-CURSO-33: curso cerrado sin curso_historico.leer es 404 en listado y detalle; con él se lee y escribir es 409', function (): void {
    $s = infConfigured('inf-closed');
    // Marca sin grupos con tramo: su baja llega a la escritura (con grupos, antes respondería `level_has_groups`).
    $s['ids']['level'] = Inf::mark($s, 'INF2');
    $reader = AcadApiHelpers::userWith($s['tenant'], $s['admin'], 'lector', ['ciclo_infantil.leer', 'ciclo_infantil.actualizar']);
    resetSessionState();
    test()->actingAs($s['admin']);
    CursoTestHelpers::setStatus($s['tenant'], $s['year'], AcademicYearStatus::Cerrado);

    foreach (infRoutes($s['ids']) as [$method, $path, $body]) {
        if ($method !== 'POST') {
            Inf::send($s, $method, $path, $body, $reader)->assertNotFound();
        }
    }

    foreach (infRoutes($s['ids']) as [$method, $path, $body]) {
        if ($method === 'GET') {
            Inf::send($s, $method, $path)->assertOk();
        } elseif ($method !== 'POST') {
            Inf::send($s, $method, $path, $body)->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
        }
    }

    Inf::send($s, 'POST', '/infant-ratio-rules', ['academic_year' => $s['ids']['year'], 'age_band' => '0-1', 'max_students_per_group' => 1, 'legal_reference' => 'x'])
        ->assertStatus(409)->assertJsonPath('type', 'urn:pge:error:academic-year-closed');
});
