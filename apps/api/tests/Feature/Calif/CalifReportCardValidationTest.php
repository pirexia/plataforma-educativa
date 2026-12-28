<?php

use App\Modules\Auth\Domain\SessionLoginMethod;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Calif\Domain\Models\ReportCardValidation;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\CursoTestHelpers;

// REQ-CALIF-002 (1.17-b1 T1), boletines-1.17-b.md §4 (P2, P3, P5 a P7), §5 y §6, CA-CALIF-182 a -185 y -187, RN-CALIF-59,
// ADR-082, INV-001, INV-002, INV-003, INV-010, INV-015: validación de boletines.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con las dos evaluaciones `cerrada` hace un minuto. */
function validationWorld(string $slug): array
{
    $s = Calif::world($slug);

    foreach (['A', 'B'] as $key) {
        Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations'][$key]->id)
            ->update(['status' => 'cerrada', 'closed_at' => now()->subMinute(), 'closed_by' => $s['admin']->id]));
    }

    return $s;
}

/** Boletín ya generado, sin pasar por la cola. */
function validationCard(array $s, string $evaluation = 'A', int $enrollment = 0, array $overrides = []): ReportCard
{
    return Calif::as($s, function () use ($s, $evaluation, $enrollment, $overrides): ReportCard {
        $run = ReportCardRun::create(['academic_year_id' => $s['year']->id, 'group_evaluation_id' => $s['evaluations'][$evaluation]->id, 'status' => 'completada', 'requested_by' => $s['admin']->id]);

        return ReportCard::create($overrides + [
            'academic_year_id' => $s['year']->id,
            'report_card_run_id' => $run->id,
            'group_evaluation_id' => $s['evaluations'][$evaluation]->id,
            'enrollment_id' => $s['enrollments'][$enrollment],
            'locale' => 'es-ES',
            'status' => 'generado',
            'validation_required' => true,
            'object_key' => 'calif-report-cards/'.bin2hex(random_bytes(8)).'.pdf',
            'sha256' => hash('sha256', "{$evaluation}-{$enrollment}"),
            'size_bytes' => 10,
            'page_count' => 1,
            'generated_at' => now(),
        ]);
    });
}

/** Petición con una sesión abierta con contraseña; `$method` `null` = sesión anterior a que se guardara la vía. */
function validationSend(array $s, object $user, string $path, array $body, ?string $method = 'local'): TestResponse
{
    resetSessionState();

    return test()->actingAs($user)->withSession($method === null ? [] : [SessionLoginMethod::SESSION_KEY => $method])
        ->withHeader('User-Agent', 'AgenteDePrueba/1.0')->json('POST', Api::url($s['tenant'], $path), $body);
}

function validateOne(array $s, ReportCard $card, ?object $user = null, ?string $method = 'local', array $body = ['statement_version' => '1']): TestResponse
{
    return validationSend($s, $user ?? $s['admin'], "/report-cards/{$card->public_id}/validation", $body, $method);
}

/** @param  list<string>  $cards */
function validateMany(array $s, array $cards, ?object $user = null, string $evaluation = 'A'): TestResponse
{
    return validationSend($s, $user ?? $s['admin'], "/group-evaluations/{$s['evaluations'][$evaluation]->public_id}/report-card-validations", ['statement_version' => '1', 'report_cards' => $cards]);
}

/** @return list<object> */
function validationRows(array $s): array
{
    return Calif::as($s, fn (): array => DB::table('report_card_validations')->orderBy('id')->get()->all());
}

/** Tutora de 2A con `boletin.firmar` en `grupo`. */
function validationTutor(array $s): object
{
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.firmar' => 'grupo', 'boletin.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();

    return $tutor;
}

test('CA-CALIF-071 REQ-CALIF-002 §6 P5: la tutora valida el boletín de su grupo y queda la evidencia N1 completa', function (): void {
    $s = validationWorld('calif-val-ok');
    $tutor = validationTutor($s);
    $card = validationCard($s);

    $stored = fn (): object => Calif::as($s, fn () => DB::table('report_cards')->where('id', $card->id)->first(['object_key', 'sha256', 'size_bytes', 'page_count', 'generated_at', 'updated_at']));
    $pdf = $stored();

    validateOne($s, $card, $tutor)->assertCreated()
        ->assertJsonPath('report_card', $card->public_id)->assertJsonPath('acting_as', 'tutor_grupo');

    // El PDF no cambia al validar, y el boletín de otro grupo es 404 sin evidencia.
    expect($stored())->toEqual($pdf);
    validateOne($s, validationCard($s, 'B', 2, ['locale' => 'en']), $tutor)->assertNotFound();
    expect(validationRows($s))->toHaveCount(1);
    expect(fn () => Calif::as($s, fn () => DB::transaction(fn () => DB::table('report_card_validations')->delete())))
        ->toThrow(QueryException::class, 'permission denied');

    $row = validationRows($s)[0];
    expect($row->sha256)->toBe($card->sha256)
        ->and($row->level)->toBe('N1')
        ->and($row->statement_version)->toBe('1')
        ->and($row->locale)->toBe('es-ES')
        ->and($row->identification_method)->toBe('local')
        ->and($row->reauthenticated)->toBeFalse()
        ->and($row->user_agent)->toBe('AgenteDePrueba/1.0')
        ->and($row->ip_address)->not->toBeNull()
        ->and($row->evidence_sha256)->toMatch('/^[0-9a-f]{64}$/')
        ->and((int) $row->user_id)->toBe((int) $tutor->id)
        ->and((int) $row->person_id)->toBe((int) $tutor->person_id);

    // Administración, con `todos`, valida en la otra evaluación como tal.
    validateOne($s, validationCard($s, 'B', 2), method: 'sso')->assertCreated()->assertJsonPath('acting_as', 'administracion');
    expect(validationRows($s)[1]->identification_method)->toBe('sso');
});

test('CA-CALIF-182 P5 INV-002: quien da clase al grupo sin tutorizarlo, con boletin.firmar en grupo, recibe 404 y no queda registro', function (): void {
    $s = validationWorld('calif-val-teacher');
    $teacher = Alum::userWithScopes($s['tenant'], $s['admin'], 'docente', ['boletin.firmar' => 'grupo', 'boletin.leer' => 'grupo']);
    Tt::postAssignment($s['tenant'], $s['admin'], $teacher, $s['api']['group'], $s['api']['subject'])->assertCreated();
    $card = validationCard($s);

    validateOne($s, $card, $teacher)->assertNotFound();
    validateMany($s, [$card->public_id], $teacher)->assertNotFound();
    expect(validationRows($s))->toBe([]);
});

test('CA-CALIF-073 RN-CALIF-09 RN-CALIF-59: la tutora de A que además imparte en B no valida B, ni suelto ni en lote, y sigue leyéndolo', function (): void {
    $s = validationWorld('calif-val-tutor-teacher');
    $tutor = validationTutor($s);
    Tt::postAssignment($s['tenant'], $s['admin'], $tutor, $s['groupB'], $s['api']['subject'])->assertCreated();
    $card = validationCard($s, 'B', 2);

    validateOne($s, $card, $tutor)->assertNotFound();
    validateMany($s, [$card->public_id], $tutor, 'B')->assertNotFound();
    expect(validationRows($s))->toBe([]);

    Calif::send($s, 'GET', "/report-cards/{$card->public_id}", user: $tutor)->assertOk();
    expect(array_column(Calif::send($s, 'GET', '/report-cards', user: $tutor)->assertOk()->json('data'), 'public_id'))
        ->toContain($card->public_id);
    // Sigue validando en el grupo que tutoriza.
    validateOne($s, validationCard($s), $tutor)->assertCreated();
});

test('REQ-CALIF-002 ADR-057 (#1172): el motor rechaza una validación cuyo curso no es el de su boletín', function (): void {
    $s = validationWorld('calif-val-year');
    $card = validationCard($s);
    validateOne($s, $card)->assertCreated();
    $row = (array) validationRows($s)[0];
    $other = (int) CursoTestHelpers::year($s['tenant'], '2099-2100', AcademicYearStatus::Planificacion, '2099-09-01', '2100-06-30')->id;

    unset($row['id']);
    $row = ['public_id' => (string) Str::ulid(), 'academic_year_id' => $other, 'user_id' => $s['users']['p']->id] + $row;

    expect(fn () => Calif::as($s, fn () => DB::transaction(fn () => DB::table('report_card_validations')->insert($row))))
        ->toThrow(QueryException::class, 'report_card_validations_tenant_year_card_foreign');
});

test('CA-CALIF-183 P7: un lote con un boletín de otra evaluación o no vigente no valida ninguno', function (): void {
    $s = validationWorld('calif-val-batch');
    $tutor = validationTutor($s);
    $good = validationCard($s);
    $other = validationCard($s, 'B', 2);
    $stale = validationCard($s, 'A', 1, ['generated_at' => now()->subHour()]);

    validateMany($s, [$good->public_id, $other->public_id], $tutor)->assertNotFound();
    // Administración alcanza ambos, pero el segundo no es de la evaluación de la ruta.
    validateMany($s, [$good->public_id, $other->public_id])->assertNotFound();
    validateMany($s, [$good->public_id, $stale->public_id], $tutor)->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.report_card_not_validatable');
    expect(validationRows($s))->toBe([]);

    $second = validationCard($s, 'A', 1, ['locale' => 'en']);
    validateMany($s, [$good->public_id, $second->public_id], $tutor)->assertOk()->assertExactJson(['validated' => 2, 'already_validated' => 0]);
    validateMany($s, [$good->public_id, $second->public_id], $tutor)->assertOk()->assertExactJson(['validated' => 0, 'already_validated' => 2]);
});

test('REQ-CALIF-002 P2 P3: no es validable el que no exige validación, el sustituido, el fallido ni el de una evaluación reabierta', function (): void {
    $s = validationWorld('calif-val-not');

    foreach ([
        validationCard($s, 'A', 0, ['validation_required' => false]),
        validationCard($s, 'A', 1, ['status' => 'sustituido']),
        validationCard($s, 'B', 2, ['status' => 'fallido']),
    ] as $card) {
        validateOne($s, $card)->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'calif.conflict.report_card_not_validatable');
    }

    $card = validationCard($s, 'A', 0, ['locale' => 'en']);
    Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations']['A']->id)->update(['status' => 'abierta', 'closed_at' => null, 'closed_by' => null]));
    validateOne($s, $card)->assertStatus(409);
    expect(validationRows($s))->toBe([]);
});

test('CA-CALIF-184 P6: repetir la validación el mismo usuario devuelve 200, con una sola fila y una sola entrada de auditoría', function (): void {
    $s = validationWorld('calif-val-repeat');
    $card = validationCard($s);

    $first = validateOne($s, $card)->assertCreated()->json('public_id');
    validateOne($s, $card)->assertOk()->assertJsonPath('public_id', $first);

    expect(validationRows($s))->toHaveCount(1)
        ->and(Alum::audit($s['tenant'], 'report_card_validation', 'created'))->toHaveCount(1);
});

test('CA-CALIF-185 INV-003 ADR-082 §4.10: la auditoría dice quién y no copia IP, agente ni huellas; la fila no se puede modificar ni borrar', function (): void {
    $s = validationWorld('calif-val-audit');
    $card = validationCard($s);
    validateOne($s, $card)->assertCreated();

    $row = validationRows($s)[0];
    $entry = Alum::audit($s['tenant'], 'report_card_validation', 'created')[0];
    $changes = is_string($entry->changes) ? $entry->changes : json_encode($entry->changes);

    expect((int) $entry->actor_user_id)->toBe((int) $s['admin']->id)
        ->and($changes)->not->toContain($row->sha256, $row->evidence_sha256, 'AgenteDePrueba', '127.0.0.1')
        ->and($changes)->toContain('acting_as', 'identification_method');

    foreach (['update' => fn () => DB::table('report_card_validations')->update(['acting_as' => 'tutor_grupo']), 'delete' => fn () => DB::table('report_card_validations')->delete()] as $name => $write) {
        expect(fn () => Calif::as($s, fn () => DB::transaction($write)))->toThrow(QueryException::class, 'permission denied', $name);
    }

    expect(fn () => Calif::as($s, fn () => ReportCardValidation::query()->first()->delete()))->toThrow(LogicException::class);
});

test('CA-CALIF-187 INV-001: el boletín y la evaluación de otro centro son 404 y no queda registro en ninguno', function (): void {
    $a = validationWorld('calif-val-iso-a');
    $b = validationWorld('calif-val-iso-b');
    $card = validationCard($b);

    validateOne($a, $card)->assertNotFound();
    validationSend($a, $a['admin'], "/group-evaluations/{$b['evaluations']['A']->public_id}/report-card-validations", ['statement_version' => '1', 'report_cards' => [$card->public_id]])->assertNotFound();
    validateMany($a, [$card->public_id])->assertNotFound();

    expect(validationRows($a))->toBe([])->and(validationRows($b))->toBe([]);
});

test('REQ-CALIF-002 [DERIVADA 2026-12-28]: una sesión sin la vía de acceso es 409 reauthentication_required y no registra nada', function (): void {
    $s = validationWorld('calif-val-reauth');
    $card = validationCard($s);

    validateOne($s, $card, method: null)->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.reauthentication_required');
    expect(validationRows($s))->toBe([]);
});

test('REQ-CALIF-002 INV-002 INV-010 §6: sin boletin.firmar es 403; versión del texto o lista no válidas, 422; curso cerrado, 409', function (): void {
    $s = validationWorld('calif-val-invalid');
    $card = validationCard($s);
    $reader = Alum::userWithScopes($s['tenant'], $s['admin'], 'lectora', ['boletin.leer' => 'todos']);

    validateOne($s, $card, $reader)->assertForbidden();
    validateMany($s, [$card->public_id], $reader)->assertForbidden();

    foreach ([[], ['statement_version' => '0'], ['statement_version' => 1]] as $body) {
        validateOne($s, $card, body: $body)->assertStatus(422)->assertJsonPath('errors.statement_version.0.code', 'calif.validation.statement_version_outdated');
    }

    foreach ([[], 'x', [$card->public_id, $card->public_id], array_fill(0, 101, $card->public_id), [1]] as $list) {
        validationSend($s, $s['admin'], "/group-evaluations/{$s['evaluations']['A']->public_id}/report-card-validations", ['statement_version' => '1', 'report_cards' => $list])
            ->assertStatus(422)->assertJsonPath('errors.report_cards.0.code', 'calif.validation.report_cards_invalid');
    }

    app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('academic_years')->where('id', $s['year']->id)->update(['status' => 'cerrado']));
    app()->forgetScopedInstances();
    validateOne($s, $card)->assertStatus(409);
    expect(validationRows($s))->toBe([]);
});

test('REQ-CALIF-002 P2: el ajuste se valida como booleano, se audita y la emisión fija la instantánea', function (): void {
    $s = validationWorld('calif-val-setting');
    $patch = fn (array $body) => Calif::send($s, 'PATCH', '/report-card-settings', $body);

    $patch(['tutor_validation_required' => 'si'])->assertStatus(422)->assertJsonPath('errors.tutor_validation_required.0.code', 'calif.validation.boolean_required');
    $patch(['tutor_validation_required' => true])->assertOk()->assertJsonPath('tutor_validation_required', true)->assertJsonPath('footer', null);
    // Fila creada solo con el ajuste: se lee como sin pie (la columna sigue `NOT NULL`, AR-16).
    Calif::send($s, 'GET', '/report-card-settings')->assertOk()->assertJsonPath('footer', null)->assertJsonPath('footer_translations', []);
    $patch(['footer_translations' => ['es-ES' => 'Pie']])->assertOk()->assertJsonPath('tutor_validation_required', true);
    $patch(['tutor_validation_required' => false])->assertOk()->assertJsonPath('footer', 'Pie');
    $patch(['tutor_validation_required' => true])->assertOk();
    expect(Alum::audit($s['tenant'], 'report_card_settings', 'created'))->toHaveCount(1)
        ->and(Alum::audit($s['tenant'], 'report_card_settings', 'updated'))->toHaveCount(3);

    Bus::fake();
    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => $s['evaluations']['A']->public_id])->assertStatus(202);
    $patch(['tutor_validation_required' => false])->assertOk();
    Calif::send($s, 'POST', '/report-card-runs', ['group_evaluation' => $s['evaluations']['B']->public_id])->assertStatus(202);

    $snapshot = fn (string $key): array => Calif::as($s, fn (): array => DB::table('report_cards')->where('group_evaluation_id', $s['evaluations'][$key]->id)->pluck('validation_required')->unique()->values()->all());
    expect($snapshot('A'))->toBe([true])->and($snapshot('B'))->toBe([false]);
});
