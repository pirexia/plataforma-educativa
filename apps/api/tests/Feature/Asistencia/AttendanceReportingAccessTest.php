<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-b T2), asistencia.md §6.1 §7, CA-ACAD-174 y CA-ACAD-189 (`CA-ACAD-174` para los endpoints 7 a 14), AR-07a, AR-07b,
// RMOD-009, INV-002, INV-015: sin sesión 401, sin permiso 403 y con el módulo no contratado 403 module-disabled antes del permiso.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('CA-ACAD-174 CA-ACAD-189 AR-07: los endpoints 7 a 14 responden 401 sin sesión, 403 sin su permiso y 403 module-disabled con el módulo no contratado', function (): void {
    $s = Att::world('acc-174');
    $nobody = Api::userWith($s['tenant'], $s['admin'], 'nadie', ['alumno.leer']);
    $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    $routes = [
        ['GET', '/attendance-marks'],
        ['GET', '/attendance-summary'],
        ['POST', '/attendance-justifications'],
        ['DELETE', "/attendance-marks/{$id}/justification"],
        ['GET', '/attendance-settings'],
        ['PUT', '/attendance-settings'],
        ['GET', '/attendance-alerts'],
        ['PATCH', "/attendance-alerts/{$id}"],
    ];

    foreach ($routes as [$method, $path]) {
        Att::send($s, null, $method, $path)->assertUnauthorized();
        Att::send($s, $nobody, $method, $path)->assertForbidden();
    }

    Att::inTenant($s, function (): void {
        DB::connection('pgsql_platform')->table('module_subscriptions')->where('module_code', 'asistencia')->update(['enabled' => false]);
        Cache::forget('modules:asistencia:enabled');
    });

    foreach ($routes as [$method, $path]) {
        $r = Att::send($s, $nobody, $method, $path)->assertForbidden();
        expect($r->json('type'))->toBe('urn:pge:error:module-disabled');
    }
});

test('CA-ACAD-174 RN-ACAD-184 INV-002: cada endpoint exige el permiso de su fila de §6.1 y no otro (aprobar no da leer, leer no da aprobar ni ajustes)', function (): void {
    $s = Att::world('acc-perm');
    $only = fn (string $local, string $code) => Api::userWith($s['tenant'], $s['admin'], $local, [$code]);
    $users = [
        'leer' => $only('solo_leer', 'asistencia.leer'),
        'aprobar' => $only('solo_aprobar', 'asistencia.aprobar'),
        'actualizar' => $only('solo_actualizar', 'asistencia.actualizar'),
        'cfg_leer' => $only('cfg_leer', 'configuracion_asistencia.leer'),
        'cfg_act' => $only('cfg_act', 'configuracion_asistencia.actualizar'),
    ];
    $id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    // Endpoint => permiso que lo abre (los demás reciben 403).
    $matrix = [
        'GET /attendance-marks' => 'leer',
        'GET /attendance-summary' => 'leer',
        'POST /attendance-justifications' => 'aprobar',
        "DELETE /attendance-marks/{$id}/justification" => 'aprobar',
        'GET /attendance-settings' => 'cfg_leer',
        'PUT /attendance-settings' => 'cfg_act',
        'GET /attendance-alerts' => 'leer',
        "PATCH /attendance-alerts/{$id}" => 'actualizar',
    ];

    foreach ($matrix as $route => $opens) {
        [$method, $path] = explode(' ', $route, 2);

        foreach ($users as $name => $user) {
            $status = Att::send($s, $user, $method, $path)->status();

            $name === $opens ? expect($status)->not->toBe(403, "{$route} con {$name}") : expect($status)->toBe(403, "{$route} con {$name}");
        }
    }
});
