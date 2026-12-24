<?php

use App\Http\Middleware\RequireIdempotencyKey;
use App\Models\IdempotencyKey;
use App\Modules\Acad\Domain\Models\TeachingAssignment;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Application\DaySheetService;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\Scope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2, correcciones de revisión), RN-ACAD-181 (C2, C5), RN-ACAD-183, RN-ACAD-177, ADR-038 §8, INV-008, INV-002,
// INV-015: legibilidad del curso en la hoja, 404 antes del 409 por curso cerrado, idempotencia por usuario sin nombres guardados
// y alcance de las sesiones propias en la hoja del día.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> */
function fixWorld(string $slug): array
{
    $s = Att::world($slug);
    $all = ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar'];
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', $all);
    // Grupo sin tutoría ni asignación, con `curso_historico.leer`: llega al curso cerrado pero no al grupo.
    $s['users']['hist'] = Api::userWithScopes($s['tenant'], $s['admin'], 'historico', ['asistencia.leer' => 'grupo', 'asistencia.crear' => 'grupo', 'curso_historico.leer' => 'todos']);

    return $s;
}

test('RN-ACAD-183 RN-ACAD-177: la hoja del día no devuelve pases de un curso cerrado a quien no tiene curso_historico.leer', function (): void {
    $s = fixWorld('fx-sheet');
    $roll = Att::roll($s, 'groupA', 'sessionP', '2026-11-02', [$s['enrollments'][0], $s['enrollments'][1]]);
    En::closeYear($s, $s['year']);

    $fetch = function (string $who) use ($s): array {
        $actor = $s['users'][$who];

        return Att::as($s, fn (): array => array_map(
            static fn ($r) => $r->public_id,
            app(AttendanceRollService::class)->rollsForSheet(app(PermissionResolver::class)->decide($actor, 'asistencia.leer'), $actor, '2026-11-02', [$s['ids']['sessionP']], $s['ids']['groupA']),
        ), $actor);
    };

    expect($fetch('p'))->toBe([])
        ->and($fetch('todos'))->toBe([])
        ->and(Att::as($s, fn (): array => array_map(static fn ($r) => $r->public_id, app(AttendanceRollService::class)->rollsForSheet(app(PermissionResolver::class)->decide($s['admin'], 'asistencia.leer'), $s['admin'], '2026-11-02', [$s['ids']['sessionP']], null))))
        ->toBe([$roll->public_id]);
});

test('RN-ACAD-181 (C2, C5): con el curso cerrado, el alta fuera de ámbito es el mismo 404 que con un grupo inexistente; solo quien alcanza el grupo recibe el 409', function (): void {
    $s = fixWorld('fx-closed');
    En::closeYear($s, $s['year']);

    $shape = function ($r): array {
        $body = $r->json();
        unset($body['request_id']);
        $headers = $r->headers->all();
        unset($headers['date'], $headers['x-request-id'], $headers['set-cookie'], $headers['cache-control']);

        return [$r->status(), $body, $headers];
    };

    $missing = $shape(Att::send($s, $s['users']['hist'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04', [], null, ['group' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])));
    $outOfScope = $shape(Att::send($s, $s['users']['hist'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04')));

    expect($missing[0])->toBe(404)
        ->and($outOfScope)->toEqual($missing);

    $inScope = Att::send($s, $s['admin'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-04'));
    expect($inScope->status())->toBe(409)
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->count()))->toBe(0);
});

test('ADR-038 §8 INV-008 RN-ACAD-181: la idempotencia del alta guarda solo el public_id (sin nombres), la repetición rehace la respuesta con el alcance de esa petición y la clave es del usuario', function (): void {
    $s = fixWorld('fx-idem');
    $body = Att::body($s, '2026-11-02', [0 => 'falta'], 'sessionP');
    $key = (string) Str::ulid();

    $first = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, $key)->assertCreated();
    $id = $first->json('public_id');

    $stored = Att::inTenant($s, fn () => IdempotencyKey::query()->where('endpoint', 'like', 'asistencia.rolls.store%')->get()->all());
    expect($stored)->toHaveCount(1)
        ->and($stored[0]->response_body)->toBe(['public_id' => $id])
        ->and($stored[0]->endpoint)->toContain('asistencia.rolls.store')
        ->and(json_encode($stored[0]->response_body))->not->toContain('Alumno');

    // El propio usuario: misma respuesta completa (con nombres), marcada como repetición.
    $again = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, $key)->assertCreated();
    expect($again->json('public_id'))->toBe($id)
        ->and($again->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and($again->json('roster'))->toHaveCount(2)
        ->and($again->headers->get('Location'))->toContain($id);

    // Otro usuario con permiso, misma clave y mismo cuerpo: no recibe lo guardado, sino su propio intento (409 roll_exists).
    $other = Att::send($s, $s['users']['todos'], 'POST', '/attendance-rolls', $body, $key);
    expect($other->status())->toBe(409)
        ->and($other->headers->get('Idempotency-Replayed'))->toBeNull()
        ->and($other->json('errors.roll.0.code'))->toBe('asistencia.conflict.roll_exists')
        ->and(json_encode($other->json()))->not->toContain('Alumno');

    // Alcance retirado: la repetición ya no devuelve el pase (404), no la respuesta antigua con nombres.
    Att::as($s, fn () => TeachingAssignment::query()->where('user_id', $s['users']['p']->id)->firstOrFail()->delete());
    $gone = Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', $body, $key)->assertNotFound();
    expect(json_encode($gone->json()))->not->toContain('Alumno');
});

test('RN-ACAD-177 INV-002: una sesión propia que la decisión no alcanza (ámbito sin resolutor) no entra en la hoja ni con su lista de alumnos', function (): void {
    $s = fixWorld('fx-sheet-scope');
    $p = $s['users']['p'];
    $date = '2026-11-02';

    // Contraste: con la decisión real (`clase`) la sesión de P entra con su lista.
    $real = Att::as($s, fn (): array => app(DaySheetService::class)->build($p, app(PermissionResolver::class)->decide($p, 'asistencia.leer'), $date, null), $p);
    expect($real['entries'])->toHaveCount(1)
        ->and($real['entries'][0]['roster'])->toHaveCount(2);

    // Una decisión con un ámbito que no alcanza grupos ni clases: nada de la sesión propia sale.
    $decision = new PermissionDecision('asistencia.leer', true, [Scope::UnidadFamiliar], []);
    $none = Att::as($s, fn (): array => app(DaySheetService::class)->build($p, $decision, $date, null), $p);

    expect($none['entries'])->toBe([])
        ->and(json_encode($none))->not->toContain('Alumno');
});

test('ADR-038 §8 CLAUDE.md §9: un registro de idempotencia ya persistido de user-imports.execute y de alum.students.store sigue encontrándose y reproduciéndose para quien lo creó (#558); las claves nuevas se acotan por usuario', function (): void {
    $s = fixWorld('fx-legacy');

    foreach (['user-imports.execute', 'alum.students.store'] as $endpoint) {
        $key = (string) Str::ulid();
        $content = '{"legado":true}';

        // `created_by` lo rellena en producción la sesión de quien escribió el registro.
        Att::inTenant($s, fn () => IdempotencyKey::forceCreate([
            'created_by' => $s['users']['todos']->id,
            'endpoint' => $endpoint,
            'idempotency_key' => $key,
            'request_body_hash' => hash('sha256', $content),
            'status' => 'completado',
            'response_status' => 201,
            'response_body' => ['guardado' => $endpoint],
            'expires_at' => now()->addHour(),
        ]));

        $request = Request::create('/x', 'POST', [], [], [], [], $content);
        $request->headers->set('Idempotency-Key', $key);
        $request->setUserResolver(fn () => $s['users']['todos']);

        $response = Att::inTenant($s, fn () => (new RequireIdempotencyKey)->handle($request, fn () => throw new LogicException('no debe reejecutar'), $endpoint));

        expect($response->getStatusCode())->toBe(201)
            ->and($response->headers->get('Idempotency-Replayed'))->toBe('true')
            ->and(json_decode((string) $response->getContent(), true))->toBe(['guardado' => $endpoint]);
    }

    // La clave nueva lleva el sufijo del usuario.
    $key = (string) Str::ulid();
    Att::send($s, $s['users']['p'], 'POST', '/attendance-rolls', Att::body($s, '2026-11-02', [], 'sessionP'), $key)->assertCreated();
    expect(Att::inTenant($s, fn () => IdempotencyKey::query()->where('idempotency_key', $key)->value('endpoint')))->toBe("asistencia.rolls.store#u{$s['users']['p']->id}");
});
