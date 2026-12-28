<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AutonomousExitHelpers as Exits;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\PrlTestHelpers as Prl;

// REQ-PRL-004, REQ-FAM-UNIT-005 (1.14c-a T3a; funcional.md «Paso 1.14c»): la salida autónoma en la puerta y el cierre de
// OPEN-FAM-UNIT-52 (solo alumnos). CA-PRL-039, -040, -041, -047, -048, -050 y -052; RN-PRL-26, -27, -30, -31; INV-001, INV-015.

beforeEach(function (): void {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'files.disk' => null]);
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Una modificación directa de una tabla del centro. */
function exitDoorWrite(array $f, string $table, array $where, array $values): void
{
    app(TenantContext::class)->runFor($f['tenant']->id, fn () => DB::table($table)->where($where)->update($values));
}

function exitDoorList(array $f, string $personPublicId)
{
    return Prl::call($f['tenant'], $f['conserje'], 'get', "/door/students/{$personPublicId}/pickup-list");
}

test('CA-PRL-039 RN-PRL-26 RN-PRL-31: con regla, matrícula y autorización vigente, conserjería registra la salida autónoma: 201 con basis autonoma, sin persona ni método, con la referencia guardada y auditada sin datos', function (): void {
    $f = Prl::autonomousDoor('prl-aut-039');
    $authorization = Exits::registerExit($f)->assertCreated()->json('public_id');

    $response = Prl::autonomousExit($f)->assertCreated();

    expect($response->json())->toMatchArray(['direction' => 'salida', 'basis' => 'autonoma', 'picked_up_by' => null, 'verification_method' => null]);

    $row = Fam::row($f['tenant'], 'student_movements', $response->json('public_id'));
    $authorizationId = (int) Fam::row($f['tenant'], 'autonomous_exit_authorizations', $authorization)->id;

    expect((int) $row->autonomous_exit_authorization_id)->toBe($authorizationId)
        ->and($row->picked_up_by_person_id)->toBeNull()
        ->and($row->guardian_student_link_id)->toBeNull()
        ->and($row->pickup_authorization_id)->toBeNull();

    $audit = app(TenantContext::class)->runFor($f['tenant']->id, fn () => DB::table('audit_logs')->where('auditable_type', 'student_movement')->get());
    expect($audit)->toHaveCount(1)
        ->and((string) $audit[0]->changes)->toContain('autonoma')->not->toContain($f['people'][0]->public_id);

    Prl::call($f['tenant'], $f['conserje'], 'get', '/student-movements/'.$response->json('public_id'))->assertOk()->assertJsonPath('basis', 'autonoma');
});

test('CA-PRL-040 RN-PRL-24 RN-PRL-26: sin autorización, retirada, fuera de vigencia, sin edad, sin regla, en Infantil, sin matrícula, sin fecha de nacimiento y con el tutor revocado o sin representación, el 422 es idéntico y no se escribe nada', function (): void {
    $f = Prl::autonomousDoor('prl-aut-040');
    $bodies = [];
    $refused = function (string $case, int $student = 0) use ($f, &$bodies): void {
        $response = Prl::autonomousExit($f, $student)->assertStatus(422);
        expect(Prl::errorCode($response, 'exit_mode'))->toBe('prl.movement.autonomous_exit_not_authorized', $case);
        $bodies[$case] = collect($response->json())->except(['instance', 'request_id', 'trace_id'])->all();
    };

    $refused('sin autorización');
    $refused('Infantil', 1);
    $refused('sin matrícula', 2);

    $authorization = Exits::registerExit($f)->assertCreated()->json('public_id');
    $where = ['public_id' => $authorization];
    $link = ['public_id' => $f['links'][0]];
    $person = ['id' => $f['people'][0]->id];

    exitDoorWrite($f, 'autonomous_exit_authorizations', $where, ['valid_from' => '2026-11-03']);
    $refused('todavía no vigente');
    exitDoorWrite($f, 'autonomous_exit_authorizations', $where, ['valid_from' => '2026-10-01', 'valid_until' => '2026-11-01']);
    $refused('caducada');
    exitDoorWrite($f, 'autonomous_exit_authorizations', $where, ['valid_until' => null]);
    // Una retirada no se deshace ni por SQL (#857): se prueba en un savepoint y se revierte.
    DB::beginTransaction();
    exitDoorWrite($f, 'autonomous_exit_authorizations', $where, ['withdrawn_at' => now(), 'withdrawn_by' => $f['admin']->id]);
    $refused('retirada');
    DB::rollBack();

    exitDoorWrite($f, 'people', $person, ['birth_date' => '2017-04-12']);
    $refused('nueve años');
    exitDoorWrite($f, 'people', $person, ['birth_date' => null]);
    $refused('sin fecha de nacimiento');
    exitDoorWrite($f, 'people', $person, ['birth_date' => '2015-04-12']);

    exitDoorWrite($f, 'autonomous_exit_age_rules', ['stage' => 'eso'], ['deleted_at' => now()]);
    $refused('sin regla');
    exitDoorWrite($f, 'autonomous_exit_age_rules', ['stage' => 'eso'], ['deleted_at' => null]);

    exitDoorWrite($f, 'guardian_student_links', $link, ['is_legal_guardian' => false, 'legal_guardian_verified_at' => null, 'legal_guardian_verified_by' => null]);
    $refused('sin representación legal');
    exitDoorWrite($f, 'guardian_student_links', $link, ['status' => 'revocado', 'revocation_reason' => 'resolucion_judicial', 'revoked_at' => now(), 'revoked_by' => $f['admin']->id, 'is_emergency_contact' => false]);
    $refused('tutor revocado');

    expect($bodies)->toHaveCount(11)
        ->and(array_unique(array_map('serialize', $bodies)))->toHaveCount(1)
        ->and(Prl::count($f['tenant'], 'student_movements'))->toBe(0);
});

test('CA-PRL-040 RN-PRL-30 ADR-092: con alum descontratado nadie sale solo ni de ninguna otra forma — la puerta no reconoce alumnos (422 student_not_found), no los busca y no se escribe nada', function (): void {
    $f = Prl::autonomousDoor('prl-aut-040m');
    Exits::registerExit($f)->assertCreated();
    app(TenantContext::class)->runFor($f['tenant']->id, function (): void {
        DB::connection('pgsql_platform')->table('module_subscriptions')->where('module_code', 'alum')->update(['enabled' => false]);
        Cache::forget('modules:alum:enabled');
    });

    expect(Prl::errorCode(Prl::autonomousExit($f)->assertStatus(422), 'student_person'))->toBe('prl.validation.student_not_found')
        ->and(Prl::count($f['tenant'], 'student_movements'))->toBe(0);

    Prl::call($f['tenant'], $f['conserje'], 'get', '/door/students?q=Al')->assertOk()->assertJsonPath('data', []);
    exitDoorList($f, $f['people'][0]->public_id)->assertNotFound();
});

test('CA-PRL-041 RN-PRL-26: exit_mode autonoma con persona o método, o en una entrada, y un modo desconocido son 422 de forma', function (): void {
    $f = Prl::autonomousDoor('prl-aut-041');
    Exits::registerExit($f)->assertCreated();
    $code = fn (array $o, string $field) => Prl::errorCode(Prl::autonomousExit($f, 0, $o)->assertStatus(422), $field);

    expect($code(['picked_up_by' => $f['people'][1]->public_id], 'picked_up_by'))->toBe('prl.validation.autonomous_with_pickup')
        ->and($code(['verification_method' => 'foto'], 'verification_method'))->toBe('prl.validation.autonomous_with_pickup')
        ->and($code(['direction' => 'entrada'], 'exit_mode'))->toBe('prl.validation.autonomous_requires_exit')
        ->and($code(['exit_mode' => 'solo'], 'exit_mode'))->toBe('prl.validation.exit_mode_invalid')
        ->and($code(['exit_mode' => 1], 'exit_mode'))->toBe('prl.validation.exit_mode_invalid')
        ->and(Prl::count($f['tenant'], 'student_movements'))->toBe(0);
});

test('CA-PRL-041 RN-PRL-09: un cuerpo sin exit_mode se comporta como siempre — misma huella de idempotencia que con acompanada, sin referencia de salida autónoma; una autónoma se repite con su clave', function (): void {
    $f = Prl::doorFamily('prl-aut-041c');
    $key = ['Idempotency-Key' => 'puerta-compat'];

    $first = Prl::exit($f, null, [], null, $key)->assertCreated();
    $again = Prl::exit($f, null, ['exit_mode' => 'acompanada'], null, $key)->assertCreated();

    // La huella guardada es la del cuerpo normalizado de `1.14b`, sin clave `exit_mode`: un reintento que cruce el despliegue casa.
    $legacy = [
        'student_person' => $f['student']->public_id, 'direction' => 'salida', 'picked_up_by' => $f['abuelo']['person'], 'verification_method' => 'foto',
        'delivered_by' => null, 'off_schedule' => false, 'off_schedule_reason' => null, 'notes' => null, 'corrects' => null, 'correction_reason' => null,
    ];
    ksort($legacy);
    $row = Fam::row($f['tenant'], 'student_movements', $first->json('public_id'));

    expect($again->json('public_id'))->toBe($first->json('public_id'))
        ->and($again->headers->get('Idempotency-Replayed'))->toBe('true')
        ->and($row->idempotency_body_hash)->toBe(hash('sha256', json_encode($legacy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
        ->and($row->autonomous_exit_authorization_id)->toBeNull();

    $g = Prl::autonomousDoor('prl-aut-041i');
    Exits::registerExit($g)->assertCreated();
    $one = Prl::autonomousExit($g, 0, [], $key)->assertCreated();
    $two = Prl::autonomousExit($g, 0, [], $key)->assertCreated();

    expect($two->json('public_id'))->toBe($one->json('public_id'))
        ->and(Prl::count($g['tenant'], 'student_movements'))->toBe(1);
});

test('CA-PRL-039 REQ-PRL-004 api.md §8.9.3: StudentMovement da el public_id de la autorización en el POST, su repetición, el detalle y el listado —también retirada—, con una sola consulta por página, y null en los demás', function (): void {
    $f = Prl::autonomousDoor('prl-aut-p5');
    $first = Exits::registerExit($f)->assertCreated()->json('public_id');
    $key = ['Idempotency-Key' => 'puerta-p5'];

    $created = Prl::autonomousExit($f, 0, [], $key)->assertCreated();
    expect($created->json('autonomous_exit_authorization'))->toBe($first)
        ->and(Prl::autonomousExit($f, 0, [], $key)->assertCreated()->json('autonomous_exit_authorization'))->toBe($first);

    Fam::call($f['tenant'], $f['admin'], 'post', "/autonomous-exit-authorizations/{$first}/withdrawal")->assertOk();
    $second = Exits::registerExit($f)->assertCreated()->json('public_id');
    Prl::autonomousExit($f)->assertCreated()->assertJsonPath('autonomous_exit_authorization', $second);

    $entry = Prl::call($f['tenant'], $f['conserje'], 'post', '/student-movements', ['student_person' => $f['people'][0]->public_id, 'direction' => 'entrada'])->assertCreated();
    expect($entry->json())->toHaveKey('autonomous_exit_authorization', null);

    Prl::call($f['tenant'], $f['conserje'], 'get', '/student-movements/'.$created->json('public_id'))->assertOk()->assertJsonPath('autonomous_exit_authorization', $first);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'autonomous_exit_authorizations')) {
            $queries[] = $query->sql;
        }
    });
    $list = Prl::call($f['tenant'], $f['conserje'], 'get', '/student-movements')->assertOk();

    expect(array_column($list->json('data'), 'autonomous_exit_authorization'))->toBe([null, $second, $first])
        ->and($queries)->toHaveCount(1);
});

test('CA-PRL-047 RN-PRL-30: una persona que no es alumno responde en la lista de puerta, la alerta y el movimiento igual que una inexistente, y el buscador no la devuelve aunque vaya antes y haya más que el límite', function (): void {
    $f = Prl::doorFamily('prl-aut-047');
    $others = [];

    // 21 personas de la unidad sin faceta de alumno, que por nombre van antes que la única alumna que casa.
    foreach (range(1, 21) as $i) {
        $others[] = $person = Fam::person($f['tenant'], 'Zoa'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'NoAlumna');
        Fam::addStudent($f['tenant'], $f['admin'], $f['unit'], $person)->assertCreated();
    }

    $student = Fam::person($f['tenant'], 'Zoraida', 'Alumna');
    Fam::addStudent($f['tenant'], $f['admin'], $f['unit'], $student)->assertCreated();
    Prl::makeStudent($f['tenant'], $student);

    expect(array_column(Prl::call($f['tenant'], $f['conserje'], 'get', '/door/students?q=Zo')->assertOk()->json('data'), 'student_person'))->toBe([$student->public_id]);

    $ghost = (string) Str::ulid();
    $tutor = Prl::personOf($f['tenant'], $f['principal']);
    $clean = fn ($response) => collect($response->json())->except(['instance', 'request_id', 'trace_id'])->all();
    $answers = fn (string $id): array => [
        $clean(exitDoorList($f, $id)->assertNotFound()),
        $clean(Prl::call($f['tenant'], $f['conserje'], 'post', '/pickup-alerts', ['student_person' => $id, 'presenter_description' => 'x'])->assertNotFound()),
        $clean(Prl::exit($f, null, ['student_person' => $id])->assertStatus(422)),
        $clean(Prl::call($f['tenant'], $f['conserje'], 'post', '/student-movements', ['student_person' => $id, 'direction' => 'entrada'])->assertStatus(422)),
        $clean(Prl::call($f['tenant'], $f['conserje'], 'post', '/student-movements', ['student_person' => $id, 'direction' => 'salida', 'exit_mode' => 'autonoma'])->assertStatus(422)),
    ];

    $missing = $answers($ghost);

    expect($answers($tutor))->toEqual($missing)
        ->and($answers($others[0]->public_id))->toEqual($missing)
        ->and($missing[2]['errors']['student_person'][0]['code'])->toBe('prl.validation.student_not_found')
        ->and(Prl::count($f['tenant'], 'student_movements'))->toBe(0)
        ->and(Prl::count($f['tenant'], 'pickup_alerts'))->toBe(0);
});

test('CA-PRL-048 RN-PRL-27: meta.autonomous_exit_allowed es true para el autorizado y false para el que no, sin fecha de nacimiento, etapa ni motivo', function (): void {
    $f = Prl::autonomousDoor('prl-aut-048');
    Exits::registerExit($f)->assertCreated();

    $allowed = exitDoorList($f, $f['people'][0]->public_id)->assertOk();
    $denied = exitDoorList($f, $f['people'][1]->public_id)->assertOk();

    expect($allowed->json('meta.autonomous_exit_allowed'))->toBeTrue()
        ->and($denied->json('meta.autonomous_exit_allowed'))->toBeFalse();

    foreach ([$allowed, $denied] as $response) {
        expect(array_keys($response->json('meta')))->toBe(['as_of', 'protocol_available', 'autonomous_exit_allowed'])
            ->and($response->getContent())->not->toContain('birth_date')->not->toContain('2015-04-12')->not->toContain('stage')->not->toContain('reason');
    }
});

test('CA-PRL-050 RN-PRL-26 INV-001: la autorización de un centro no permite salir en otro, y desde A no se escribe ni se lee nada del alumno de B', function (): void {
    $a = Prl::autonomousDoor('prl-aut-050a');
    $b = Prl::autonomousDoor('prl-aut-050b');
    Exits::registerExit($b)->assertCreated();

    expect(Prl::errorCode(Prl::autonomousExit($a)->assertStatus(422), 'exit_mode'))->toBe('prl.movement.autonomous_exit_not_authorized');
    exitDoorList($a, $a['people'][0]->public_id)->assertOk()->assertJsonPath('meta.autonomous_exit_allowed', false);
    exitDoorList($a, $b['people'][0]->public_id)->assertNotFound();

    $foreign = Prl::autonomousExit($a, 0, ['student_person' => $b['people'][0]->public_id])->assertStatus(422);

    expect(Prl::errorCode($foreign, 'student_person'))->toBe('prl.validation.student_not_found')
        ->and(Prl::count($a['tenant'], 'student_movements'))->toBe(0)
        ->and(Prl::count($b['tenant'], 'student_movements'))->toBe(0);

    Prl::autonomousExit($b)->assertCreated();
    expect(Prl::count($a['tenant'], 'student_movements'))->toBe(0);
});

test('CA-PRL-052 datos.md §8.10.4: el motor rechaza una salida sin persona y sin autorización, con las dos, o autónoma en una entrada', function (): void {
    $f = Prl::autonomousDoor('prl-aut-052');
    $authorization = Exits::registerExit($f)->assertCreated()->json('public_id');
    $authorizationId = (int) Fam::row($f['tenant'], 'autonomous_exit_authorizations', $authorization)->id;

    $insert = function (array $overrides) use ($f): ?string {
        try {
            app(TenantContext::class)->runFor($f['tenant']->id, fn () => DB::transaction(fn () => DB::table('student_movements')->insert($overrides + [
                'tenant_id' => $f['tenant']->id, 'public_id' => (string) Str::ulid(), 'student_person_id' => $f['people'][0]->id, 'direction' => 'salida',
                'off_schedule' => false, 'delivered_by' => $f['conserje']->id, 'recorded_by' => $f['conserje']->id, 'occurred_at' => now(),
            ])));
        } catch (QueryException $e) {
            return $e->getMessage();
        }

        return null;
    };
    $autonomous = ['basis' => 'autonoma', 'autonomous_exit_authorization_id' => $authorizationId];

    expect($insert([]))->toContain('student_movements_exit_shape_check')
        ->and($insert(['basis' => 'autonoma']))->toContain('student_movements_basis_reference_v2_check')
        ->and($insert(['autonomous_exit_authorization_id' => $authorizationId]))->toContain('student_movements_basis_reference_v2_check')
        ->and($insert($autonomous + ['picked_up_by_person_id' => $f['people'][1]->id, 'verification_method' => 'foto']))->toContain('student_movements_exit_shape_check')
        ->and($insert($autonomous + ['direction' => 'entrada']))->toContain('student_movements_exit_shape_check')
        ->and($insert(['basis' => 'autonoma', 'autonomous_exit_authorization_id' => 999999999]))->toContain('student_movements_tenant_autonomous_exit_foreign')
        ->and($insert($autonomous))->toBeNull();
});
