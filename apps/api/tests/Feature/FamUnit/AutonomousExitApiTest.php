<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AutonomousExitHelpers as Exit_;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-FAM-UNIT-005, REQ-PRL-004 (1.14c-a T2), REQ-PRL/api.md §8.9.1, §8.9.2. CA-PRL-044 a -046, -049 a -051.
// INV-001, INV-002, INV-003, INV-010, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Las siete operaciones, con un id y un cuerpo válidos de forma. */
function exitEndpoints(string $id): array
{
    return [
        ['get', '/autonomous-exit-authorizations', []],
        ['get', "/autonomous-exit-authorizations/{$id}", []],
        ['post', '/autonomous-exit-authorizations', ['student_person' => $id, 'authorized_by' => $id, 'terms_version' => $id, 'channel' => 'presencial']],
        ['post', "/autonomous-exit-authorizations/{$id}/withdrawal", []],
        ['get', '/autonomous-exit-age-rules', []],
        ['put', '/autonomous-exit-age-rules', ['stage' => 'eso', 'min_age_years' => 11]],
        ['delete', "/autonomous-exit-age-rules/{$id}", []],
    ];
}

test('REQ-PRL-004 REQ-FAM-UNIT-005 CA-PRL-046 RN-PRL-22 RN-PRL-23: alta, segunda 409, retirada con motivo, segunda retirada 409 y nueva alta', function (): void {
    $f = Exit_::scenario('ex-ciclo');
    ['tenant' => $tenant, 'admin' => $admin] = $f;

    $response = Exit_::registerExit($f)->assertCreated();
    $created = $response->json();
    $response->assertHeader('Location', url("/api/v1/autonomous-exit-authorizations/{$created['public_id']}"));

    expect($created['student_person'])->toBe($f['people'][0]->public_id)
        ->and($created['student_display_name'])->toContain('Uno')
        ->and($created['authorized_by'])->toBe($f['guardian'])
        ->and($created['authorized_by_display_name'])->not->toBe('')
        ->and($created['terms_version'])->toBe(['public_id' => $f['text'], 'version' => 1])
        ->and($created['valid_from'])->toBe('2026-11-02')
        ->and($created['valid_until'])->toBeNull()
        ->and($created['status'])->toBe('vigente')
        ->and($created['recorded_by'])->toBe($admin->public_id)
        ->and($created['recorded_by_display_name'])->toBeString()->not->toBe('')
        ->and($created['withdrawn_by_display_name'])->toBeNull()
        ->and(array_keys($created))->not->toContain('birth_date', 'stage', 'id', 'student_person_id', 'guardian_student_link_id');

    // CA-PRL-054: los esquemas de OpenAPI describen exactamente las claves que la API devuelve.
    $schemas = Yaml::parseFile(base_path('openapi/components.yaml'))['components']['schemas'];
    $rule = Fam::call($tenant, $admin, 'get', '/autonomous-exit-age-rules')->assertOk()->json('data.0');

    expect(array_keys($created))->toEqualCanonicalizing($schemas['AutonomousExitAuthorization']['required'])
        ->and(array_keys($rule))->toEqualCanonicalizing($schemas['AutonomousExitAgeRule']['required']);

    Exit_::registerExit($f)->assertStatus(409)->assertJsonPath('errors.student_person.0.code', 'fam_unit.autonomous_exit.already_active');

    Fam::call($tenant, $admin, 'post', "/autonomous-exit-authorizations/{$created['public_id']}/withdrawal", ['notes' => str_repeat('a', 501)])
        ->assertStatus(422)->assertJsonPath('errors.notes.0.code', 'fam_unit.validation.text_too_long');

    $withdrawn = Fam::call($tenant, $admin, 'post', "/autonomous-exit-authorizations/{$created['public_id']}/withdrawal", ['notes' => 'motivo-libre'])->assertOk()->json();

    expect($withdrawn['status'])->toBe('retirada')
        ->and($withdrawn['withdrawn_at'])->not->toBeNull()
        ->and($withdrawn['withdrawn_by'])->toBe($admin->public_id)
        ->and($withdrawn['withdrawn_by_display_name'])->toBe($created['recorded_by_display_name'])
        ->and($withdrawn['withdrawal_notes'])->toBe('motivo-libre');

    Fam::call($tenant, $admin, 'post', "/autonomous-exit-authorizations/{$created['public_id']}/withdrawal")
        ->assertStatus(409)->assertJsonPath('errors.status.0.code', 'fam_unit.autonomous_exit.invalid_transition');

    $second = Exit_::registerExit($f, 0, ['valid_from' => '2026-11-03', 'valid_until' => '2027-06-30'])->assertCreated()->json('public_id');
    $list = fn (string $query = ''): array => Fam::call($tenant, $admin, 'get', "/autonomous-exit-authorizations{$query}")->assertOk()->json('data');

    expect(collect($list())->pluck('public_id')->all())->toEqualCanonicalizing([$second, $created['public_id']])
        ->and(collect($list('?status=vigente'))->pluck('public_id')->all())->toBe([$second])
        ->and(collect($list('?status=retirada'))->pluck('public_id')->all())->toBe([$created['public_id']])
        ->and($list('?student_person='.$f['people'][0]->public_id))->toHaveCount(2)
        ->and($list('?student_person='.$f['people'][1]->public_id))->toBe([])
        ->and($list('?student_person='.(string) Str::ulid()))->toBe([]);

    Fam::call($tenant, $admin, 'get', "/autonomous-exit-authorizations/{$second}")->assertOk()->assertJsonPath('valid_until', '2027-06-30');
    Fam::call($tenant, $admin, 'get', '/autonomous-exit-authorizations?status=otra')->assertStatus(422);
    Fam::call($tenant, $admin, 'get', '/autonomous-exit-authorizations?per_page=101')->assertStatus(422);
    Fam::call($tenant, $admin, 'get', '/autonomous-exit-authorizations/'.Str::ulid())->assertNotFound();
});

test('CA-PRL-044 RN-PRL-21: sin representación legal, revocado, sin vínculo o desconocido dan el mismo cuerpo y no se escribe nada', function (): void {
    $f = Exit_::scenario('ex-tutor');
    ['tenant' => $tenant, 'admin' => $admin, 'unit' => $unit, 'people' => $people] = $f;

    $noRepresentation = Exit_::guardian($tenant, $admin, 'sinrep', $unit);
    Fam::link($tenant, $admin, $noRepresentation, $people[0])->assertCreated();
    $revoked = Exit_::guardian($tenant, $admin, 'revocado', $unit);
    $link = Fam::link($tenant, $admin, $revoked, $people[0], ['is_legal_guardian' => true])->assertCreated()->json('public_id');
    Fam::call($tenant, $admin, 'post', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertOk();
    $unlinked = Exit_::guardian($tenant, $admin, 'sinvinculo', $unit);

    $bodies = [];

    foreach ([$noRepresentation, $revoked, $unlinked, (string) Str::ulid()] as $guardian) {
        $response = Exit_::registerExit($f, 0, ['authorized_by' => $guardian])->assertStatus(422)
            ->assertJsonPath('errors.authorized_by.0.code', 'fam_unit.autonomous_exit.guardian_not_eligible');
        $bodies[] = collect($response->json())->except(['instance', 'request_id', 'trace_id'])->all();
    }

    expect(array_unique(array_map('serialize', $bodies)))->toHaveCount(1)
        ->and(Fam::call($tenant, $admin, 'get', '/autonomous-exit-authorizations')->json('data'))->toBe([]);
});

test('CA-PRL-045 RN-PRL-25: first_cycle, no_rule, no_stage y not_student; la edad no se exige al crear', function (): void {
    $f = Exit_::scenario('ex-alumno', withRule: false);
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $tutorPerson = Fam::person($tenant, 'Adulto', 'NoAlumno');

    $reason = fn (int $student, array $overrides = []): ?string => Exit_::registerExit($f, $student, $overrides)->assertStatus(422)
        ->assertJsonPath('errors.student_person.0.code', 'fam_unit.autonomous_exit.student_not_eligible')
        ->json('errors.student_person.0.params.reason');

    expect($reason(1))->toBe('first_cycle')
        ->and($reason(0))->toBe('no_rule')
        ->and($reason(2))->toBe('no_stage')
        ->and($reason(0, ['student_person' => $tutorPerson->public_id]))->toBe('not_student');

    // Regla de 14 años: el alumno de 11 obtiene la autorización igualmente.
    Fam::call($tenant, $admin, 'put', '/autonomous-exit-age-rules', ['stage' => 'eso', 'min_age_years' => 14])->assertOk();
    Exit_::registerExit($f)->assertCreated();
});

test('RN-PRL-25 api.md §8.9.1 INV-010: texto no publicado, fechas, canal y referencias inválidas no escriben nada', function (): void {
    $f = Exit_::scenario('ex-forma');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $code = fn (array $overrides, string $field): ?string => Exit_::registerExit($f, 0, $overrides)->assertStatus(422)->json("errors.{$field}.0.code");
    $draft = Fam::call($tenant, $admin, 'post', '/terms-versions', [
        'kind' => 'autorizacion_salida_autonoma',
        'title_translations' => ['es-ES' => 'Borrador'],
        'body_translations' => ['es-ES' => 'Borrador.'],
    ])->assertCreated()->json('public_id');

    expect($code(['terms_version' => $draft], 'terms_version'))->toBe('fam_unit.autonomous_exit.text_not_published')
        ->and($code(['terms_version' => (string) Str::ulid()], 'terms_version'))->toBe('fam_unit.autonomous_exit.text_not_published')
        ->and($code(['valid_from' => '2026-11-01'], 'valid_from'))->toBe('fam_unit.autonomous_exit.valid_from_in_past')
        ->and($code(['valid_from' => '2026-11-05', 'valid_until' => '2026-11-04'], 'valid_until'))->toBe('fam_unit.validation.date_range_invalid')
        ->and($code(['valid_until' => '2026-13-01'], 'valid_until'))->toBe('fam_unit.validation.date_invalid')
        ->and($code(['channel' => 'telefono'], 'channel'))->toBe('fam_unit.validation.channel_invalid')
        ->and($code(['channel' => null], 'channel'))->toBe('fam_unit.validation.required')
        ->and($code(['student_person' => (string) Str::ulid()], 'student_person'))->toBe('fam_unit.validation.student_not_found')
        ->and($code(['authorized_by' => 'no-es-ulid'], 'authorized_by'))->toBe('fam_unit.validation.reference_invalid')
        ->and(Alum::count($tenant, 'autonomous_exit_authorizations'))->toBe(0);
});

test('RN-PRL-22: si otra alta se confirma entre la comprobación y el INSERT, el índice único responde 409 y no 500', function (): void {
    $f = Exit_::scenario('ex-carrera');
    $done = false;
    [$linkId, $termsId] = app(TenantContext::class)->runFor($f['tenant']->id, fn (): array => [
        (int) DB::table('guardian_student_links')->where('public_id', $f['links'][0])->value('id'),
        (int) DB::table('terms_versions')->where('public_id', $f['text'])->value('id'),
    ]);

    DB::listen(function ($query) use (&$done, $f, $linkId, $termsId): void {
        if ($done || ! str_contains($query->sql, 'select exists') || ! str_contains($query->sql, 'autonomous_exit_authorizations')) {
            return;
        }

        $done = true;
        // En la misma conexión: los datos del escenario no están confirmados (`DatabaseTransactions`).
        DB::table('autonomous_exit_authorizations')->insert([
            'tenant_id' => $f['tenant']->id, 'public_id' => (string) Str::ulid(), 'student_person_id' => $f['people'][0]->id,
            'guardian_student_link_id' => $linkId, 'terms_version_id' => $termsId,
            'channel' => 'presencial', 'valid_from' => '2026-11-02', 'recorded_by' => $f['admin']->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    Exit_::registerExit($f)->assertStatus(409)->assertJsonPath('errors.student_person.0.code', 'fam_unit.autonomous_exit.already_active');

    expect($done)->toBeTrue();
});

test('REQ-FAM-UNIT-005 api.md §8.9.2: PUT crea o actualiza, infantil y códigos desconocidos no, edad de 1 a 18, DELETE lógico y 404', function (): void {
    $f = Exit_::scenario('ex-reglas', withRule: false);
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $put = fn (string $stage, mixed $age) => Fam::call($tenant, $admin, 'put', '/autonomous-exit-age-rules', ['stage' => $stage] + ($age === null ? [] : ['min_age_years' => $age]));

    expect($put('eso', 12)->assertOk()->json())->toMatchArray(['stage' => 'eso', 'min_age_years' => 12, 'updated_by' => $admin->public_id]);
    $put('primaria', 10)->assertOk();
    $put('eso', 13)->assertOk()->assertJsonPath('min_age_years', 13);
    $put('eso', 13)->assertOk();

    $list = Fam::call($tenant, $admin, 'get', '/autonomous-exit-age-rules')->assertOk()->json('data');
    expect(array_column($list, 'min_age_years', 'stage'))->toBe(['primaria' => 10, 'eso' => 13]);

    foreach (['infantil', 'otra'] as $stage) {
        $put($stage, 10)->assertStatus(422)->assertJsonPath('errors.stage.0.code', 'fam_unit.autonomous_exit.stage_not_allowed');
    }

    foreach ([0, 19, '10', 10.5] as $age) {
        $put('fp', $age)->assertStatus(422)->assertJsonPath('errors.min_age_years.0.code', 'fam_unit.validation.integer_out_of_range');
    }

    $put('fp', null)->assertStatus(422)->assertJsonPath('errors.min_age_years.0.code', 'fam_unit.validation.required');
    $put('fp', 1)->assertOk();
    $put('universidad', 18)->assertOk();

    Fam::call($tenant, $admin, 'put', '/autonomous-exit-age-rules', ['min_age_years' => 12])->assertStatus(422)->assertJsonPath('errors.stage.0.code', 'fam_unit.validation.required');

    $eso = array_column(Fam::call($tenant, $admin, 'get', '/autonomous-exit-age-rules')->json('data'), 'public_id', 'stage')['eso'];
    Fam::call($tenant, $admin, 'delete', "/autonomous-exit-age-rules/{$eso}")->assertNoContent();
    Fam::call($tenant, $admin, 'delete', "/autonomous-exit-age-rules/{$eso}")->assertNotFound();

    expect(array_column(Fam::call($tenant, $admin, 'get', '/autonomous-exit-age-rules')->json('data'), 'stage'))->toBe(['primaria', 'fp', 'universidad']);

    // Tras la baja se puede volver a crear (borrado lógico, único entre las vivas).
    $put('eso', 12)->assertOk();
});

test('CA-PRL-051 INV-003 RN-PRL-31: cada alta, retirada y cambio de regla por la API deja una fila, sin nombres, nacimiento ni motivo', function (): void {
    $f = Exit_::scenario('ex-audit');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $id = Exit_::registerExit($f)->assertCreated()->json('public_id');
    Fam::call($tenant, $admin, 'post', "/autonomous-exit-authorizations/{$id}/withdrawal", ['notes' => 'motivo-libre-secreto'])->assertOk();
    $rule = Fam::call($tenant, $admin, 'put', '/autonomous-exit-age-rules', ['stage' => 'eso', 'min_age_years' => 11])->assertOk()->json('public_id');
    Fam::call($tenant, $admin, 'delete', "/autonomous-exit-age-rules/{$rule}")->assertNoContent();
    Fam::call($tenant, $admin, 'get', "/autonomous-exit-authorizations/{$id}")->assertOk();

    $count = fn (string $type, ?string $event = null): int => count(Fam::audit($tenant, $type, $event));

    expect($count('autonomous_exit_authorization', 'created'))->toBe(1)
        ->and($count('autonomous_exit_authorization', 'updated'))->toBe(1)
        ->and($count('autonomous_exit_authorization', 'read'))->toBe(0)
        ->and($count('autonomous_exit_age_rule', 'created'))->toBe(1)
        ->and($count('autonomous_exit_age_rule', 'updated'))->toBe(1)
        ->and($count('autonomous_exit_age_rule', 'deleted'))->toBe(1)
        ->and(json_encode(Fam::audit($tenant, 'autonomous_exit_authorization')))->not->toContain('motivo-libre-secreto')->not->toContain('2015-04-12')->not->toContain('Uno');
});

test('CA-PRL-049 INV-002 RPERM-007: sin permiso, con ámbito unidad_familiar de otros recursos o con deny, 403 en las siete operaciones', function (): void {
    $f = Exit_::scenario('ex-permisos');
    ['tenant' => $tenant, 'admin' => $admin] = $f;
    $id = Exit_::registerExit($f)->assertCreated()->json('public_id');

    $nobody = Fam::userWith($tenant, $admin, 'nadie', ['familia.leer' => 'todos']);
    $tutor = Fam::pickupGuardianUser($tenant, $admin, 'tutorlector');
    $codes = ['salida_autonoma.leer', 'salida_autonoma.crear', 'salida_autonoma.actualizar', 'regla_salida_autonoma.leer', 'regla_salida_autonoma.actualizar'];
    $denied = Fam::userWithRoles($tenant, $admin, 'denegado', [
        'si' => array_fill_keys($codes, ['allow', 'todos']),
        'no' => array_fill_keys($codes, ['deny', 'todos']),
    ]);

    foreach ([$nobody, $tutor, $denied] as $user) {
        foreach (exitEndpoints($id) as [$method, $path, $body]) {
            expect(Fam::call($tenant, $user, $method, $path, $body)->status())->toBe(403, "{$method} {$path}");
        }
    }

    // El permiso de leer no concede escribir.
    $reader = Fam::userWith($tenant, $admin, 'lector', ['salida_autonoma.leer' => 'todos', 'regla_salida_autonoma.leer' => 'todos']);

    foreach (exitEndpoints($id) as [$method, $path, $body]) {
        expect(Fam::call($tenant, $reader, $method, $path, $body)->status())->toBe($method === 'get' ? 200 : 403, "{$method} {$path}");
    }
});

test('CA-PRL-050 INV-001 RMOD-009: desde otro centro nada del primero se ve ni se toca; con fam_unit descontratado, 403 module-disabled', function (): void {
    $a = Exit_::scenario('ex-centro-a');
    $id = Exit_::registerExit($a)->assertCreated()->json('public_id');
    $b = Exit_::scenario('ex-centro-b', withRule: false);
    $call = fn (string $method, string $path, array $body = []) => Fam::call($b['tenant'], $b['admin'], $method, $path, $body);

    expect($call('get', '/autonomous-exit-authorizations')->assertOk()->json('data'))->toBe([])
        ->and($call('get', '/autonomous-exit-authorizations?student_person='.$a['people'][0]->public_id)->json('data'))->toBe([])
        ->and($call('get', '/autonomous-exit-age-rules')->assertOk()->json('data'))->toBe([]);

    $call('get', "/autonomous-exit-authorizations/{$id}")->assertNotFound();
    $call('post', "/autonomous-exit-authorizations/{$id}/withdrawal")->assertNotFound();
    $foreignRule = Fam::call($a['tenant'], $a['admin'], 'get', '/autonomous-exit-age-rules')->json('data.0.public_id');
    $call('delete', "/autonomous-exit-age-rules/{$foreignRule}")->assertNotFound();
    $call('put', '/autonomous-exit-age-rules', ['stage' => 'eso', 'min_age_years' => 15])->assertOk();
    Exit_::registerExit($b, 0, ['student_person' => $a['people'][0]->public_id])->assertStatus(422)->assertJsonPath('errors.student_person.0.code', 'fam_unit.validation.student_not_found');
    Exit_::registerExit($b, 0, ['authorized_by' => $a['guardian']])->assertStatus(422)->assertJsonPath('errors.authorized_by.0.code', 'fam_unit.autonomous_exit.guardian_not_eligible');
    Exit_::registerExit($b, 0, ['terms_version' => $a['text']])->assertStatus(422)->assertJsonPath('errors.terms_version.0.code', 'fam_unit.autonomous_exit.text_not_published');

    expect(Fam::call($a['tenant'], $a['admin'], 'get', '/autonomous-exit-age-rules')->json('data.0.min_age_years'))->toBe(10)
        ->and(Fam::call($a['tenant'], $a['admin'], 'get', "/autonomous-exit-authorizations/{$id}")->json('status'))->toBe('vigente');

    Fam::disableModule($a['tenant']);

    foreach (exitEndpoints($id) as [$method, $path, $body]) {
        Fam::call($a['tenant'], $a['admin'], $method, $path, $body)->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
    }
});
