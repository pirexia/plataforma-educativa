<?php

use App\Modules\Auth\Domain\SessionLoginMethod;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-002 (1.17-b1 T2), boletines-1.17-b.md §4 (P1, P2, P4, P9) y §8: CA-CALIF-180, -181 y -186, RN-CALIF-59,
// INV-001, INV-002, INV-010, INV-015: freno a publicar, visibilidad familiar y campos de lectura.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con las dos evaluaciones `cerrada` hace un minuto. */
function publicationWorld(string $slug): array
{
    $s = Calif::world($slug);

    foreach (['A', 'B'] as $key) {
        Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations'][$key]->id)
            ->update(['status' => 'cerrada', 'closed_at' => now()->subMinute(), 'closed_by' => $s['admin']->id]));
    }

    return $s;
}

/** Boletín ya generado, sin pasar por la cola. */
function publicationCard(array $s, string $evaluation = 'A', int $enrollment = 0, array $overrides = []): ReportCard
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

function publicationValidate(array $s, ReportCard $card): TestResponse
{
    resetSessionState();

    return test()->actingAs($s['admin'])->withSession([SessionLoginMethod::SESSION_KEY => 'local'])
        ->json('POST', Api::url($s['tenant'], "/report-cards/{$card->public_id}/validation"), ['statement_version' => '1']);
}

function publicationPublish(array $s, string $evaluation = 'A'): TestResponse
{
    return Calif::send($s, 'POST', "/group-evaluations/{$s['evaluations'][$evaluation]->public_id}/publication");
}

/** Tutor legal del alumno de la primera matrícula. */
function publicationFamily(array $s): object
{
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U-pub');
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $user = Alum::userWithScopes($s['tenant'], $s['admin'], 'familia', ['boletin.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $user, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person, ['is_legal_guardian' => true])->assertCreated();

    return $user;
}

/** @return list<string> */
function familyList(array $s, object $family): array
{
    return array_column(Calif::send($s, 'GET', '/report-cards', user: $family)->assertOk()->json('data'), 'public_id');
}

test('CA-CALIF-180 P1 P4: el boletín emitido tras publicar y sin validar no existe para la familia hasta validarlo', function (): void {
    $s = publicationWorld('calif-pub-hidden');
    $family = publicationFamily($s);

    // Sin boletines emitidos se publica (P4).
    publicationPublish($s)->assertOk();
    $card = publicationCard($s);

    expect(familyList($s, $family))->toBe([]);
    Calif::send($s, 'GET', "/report-cards/{$card->public_id}", user: $family)->assertNotFound();
    Calif::send($s, 'GET', "/report-cards/{$card->public_id}/download", user: $family)->assertNotFound();
    // El personal lo ve siempre.
    Calif::send($s, 'GET', "/report-cards/{$card->public_id}")->assertOk();

    publicationValidate($s, $card)->assertCreated();

    expect(familyList($s, $family))->toBe([$card->public_id]);
    Calif::send($s, 'GET', "/report-cards/{$card->public_id}", user: $family)->assertOk();
});

test('CA-CALIF-181 P2: activar la opción no oculta a la familia un boletín ya publicado', function (): void {
    $s = publicationWorld('calif-pub-snapshot');
    $family = publicationFamily($s);
    $card = publicationCard($s, overrides: ['validation_required' => false]);
    publicationPublish($s)->assertOk();

    Calif::send($s, 'PATCH', '/report-card-settings', ['tutor_validation_required' => true])->assertOk();

    expect(familyList($s, $family))->toBe([$card->public_id]);
    Calif::send($s, 'GET', "/report-cards/{$card->public_id}", user: $family)->assertOk();
});

test('CA-CALIF-070 REQ-CALIF-002 RN-CALIF-59 P4 INV-010: publicar con vigentes sin validar es 409 con el recuento; los no vigentes no cuentan', function (): void {
    $s = publicationWorld('calif-pub-block');
    $first = publicationCard($s);
    $second = publicationCard($s, 'A', 1);
    // Ni el sustituido, ni el anterior al cierre, ni el que no exige validación frenan.
    publicationCard($s, 'A', 0, ['locale' => 'en', 'status' => 'sustituido']);
    publicationCard($s, 'A', 1, ['locale' => 'en', 'generated_at' => now()->subHour()]);
    publicationCard($s, 'A', 0, ['locale' => 'de', 'validation_required' => false]);

    publicationPublish($s)->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.report_cards_not_validated')
        ->assertJsonPath('errors.conflict.0.params.count', 2);

    publicationValidate($s, $first)->assertCreated();
    publicationPublish($s)->assertStatus(409)->assertJsonPath('errors.conflict.0.params.count', 1);
    expect(Calif::as($s, fn () => DB::table('group_evaluations')->where('id', $s['evaluations']['A']->id)->value('published_at')))->toBeNull();

    publicationValidate($s, $second)->assertCreated();
    publicationPublish($s)->assertOk();
});

test('CA-CALIF-186 P4: la publicación del período omite la evaluación sin validar y la cuenta', function (): void {
    $s = publicationWorld('calif-pub-period');
    publicationValidate($s, publicationCard($s))->assertCreated();
    publicationCard($s, 'B', 2);

    $period = Calif::as($s, fn () => DB::table('evaluation_periods')->where('id', $s['evaluations']['A']->evaluation_period_id)->value('public_id'));

    Calif::send($s, 'POST', "/evaluation-periods/{$period}/publication")->assertOk()
        ->assertExactJson(['published' => 1, 'already_published' => 0, 'still_open' => 0, 'not_validated' => 1]);

    $published = Calif::as($s, fn (): array => DB::table('group_evaluations')->whereNotNull('published_at')->pluck('id')->map(fn ($id): int => (int) $id)->all());
    expect($published)->toBe([(int) $s['evaluations']['A']->id]);
});

test('REQ-CALIF-002 P9 INV-002: el personal ve grupo, período, vigencia y validación; la familia, ninguno', function (): void {
    $s = publicationWorld('calif-pub-fields');
    $family = publicationFamily($s);
    $card = publicationCard($s);
    $staffFields = ['group_name', 'evaluation_period_name', 'current', 'validation_required', 'validated_at', 'validated_by_name'];

    Calif::send($s, 'GET', "/report-cards/{$card->public_id}")->assertOk()
        ->assertJsonPath('current', true)->assertJsonPath('validation_required', true)
        ->assertJsonPath('validated_at', null)->assertJsonPath('validated_by_name', null);

    publicationValidate($s, $card)->assertCreated();
    publicationPublish($s)->assertOk();

    $staff = Calif::send($s, 'GET', "/report-cards/{$card->public_id}")->assertOk()->json();
    expect($staff['group_name'])->not->toBeEmpty()
        ->and($staff['evaluation_period_name'])->not->toBeEmpty()
        ->and($staff['validated_at'])->not->toBeNull()
        ->and($staff['validated_by_name'])->not->toBeEmpty()
        ->and(array_keys($staff))->not->toContain('sha256', 'object_key');

    $seen = Calif::send($s, 'GET', '/report-cards', user: $family)->assertOk()->json('data.0');
    expect(array_intersect(array_keys($seen), $staffFields))->toBe([]);
});

test('REQ-CALIF-002 P9: la evaluación dice si se pueden emitir y validar sus boletines, con la regla de escritura', function (): void {
    $s = publicationWorld('calif-pub-can');
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['evaluacion.leer' => 'grupo', 'boletin.crear' => 'grupo', 'boletin.firmar' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    $teacher = Alum::userWithScopes($s['tenant'], $s['admin'], 'docente', ['evaluacion.leer' => 'grupo', 'boletin.crear' => 'grupo', 'boletin.firmar' => 'grupo']);
    Tt::postAssignment($s['tenant'], $s['admin'], $teacher, $s['api']['group'], $s['api']['subject'])->assertCreated();
    $path = "/group-evaluations/{$s['evaluations']['A']->public_id}";

    foreach ([[$s['admin'], true], [$tutor, true], [$teacher, false]] as [$user, $expected]) {
        Calif::send($s, 'GET', $path, user: $user)->assertOk()
            ->assertJsonPath('can_issue_report_cards', $expected)
            ->assertJsonPath('can_validate_report_cards', $expected);
    }
});
