<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001 (1.16-a), RN-CALIF-29, CA-CALIF-020, RN-CURSO-60, INV-001, INV-004, INV-015: el veto de `calif` en el
// registro único de `alum`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Escenario con una matrícula; `calif` contratado o no. */
function califEnrollmentScenario(string $slug, bool $contracted): array
{
    $s = En::scenario($slug);

    if ($contracted) {
        resetSessionState();
        contractModule($s['tenant'], 'calif');
    }

    $s['enrollment'] = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 0)));

    return $s;
}

/** Una calificación viva de la matrícula del escenario, con sus padres (escala, período y evaluación de grupo). */
function califGradeFor(array $s): void
{
    resetSessionState();
    $scale = Tt::send($s['tenant'], $s['admin'], 'POST', '/grading-scales', Scales::numeric($s['year']->public_id))->assertCreated()->json('public_id');
    $subject = Api::row($s['tenant'], 'subjects', $s['api']['subject']);

    En::as($s['tenant'], $s['admin'], function () use ($s, $scale, $subject): void {
        $year = $s['year']->id;
        $level = Api::row($s['tenant'], 'education_levels', $s['api']['level'])->id;
        $period = Calif::period(['year' => $s['year'], 'ids' => ['level' => $level]]);
        $evaluation = GroupEvaluation::create(['academic_year_id' => $year, 'evaluation_period_id' => $period->id, 'group_id' => $s['enrollment']->group_id]);
        Grade::create([
            'academic_year_id' => $year,
            'group_evaluation_id' => $evaluation->id,
            'enrollment_id' => $s['enrollment']->id,
            'subject_id' => $subject->id,
            'grading_scale_id' => Api::row($s['tenant'], 'grading_scales', $scale)->id,
            'comment' => 'Calificación de prueba',
        ]);
    });
}

function califAnnul(array $s): void
{
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $s['enrollment']->public_id));
}

test('RN-CALIF-29 RN-CALIF-75: calif registra en alum dos vetos (notas y competencias), ambos de anulación', function (): void {
    $vetoes = array_values(array_filter(app(EnrollmentVetoRegistry::class)->all(), fn (EnrollmentVeto $v): bool => $v->moduleCode() === 'calif'));

    expect($vetoes)->toHaveCount(2)
        ->and($vetoes[0]->appliesTo())->toBe(EnrollmentVetoCase::Annulment)
        ->and($vetoes[1]->appliesTo())->toBe(EnrollmentVetoCase::Annulment);
});

test('RN-CALIF-29 RN-CURSO-60: con calif no contratado el veto no se ejecuta y la matrícula se anula', function (): void {
    $s = califEnrollmentScenario('calif-veto-off', contracted: false);

    califAnnul($s);

    expect(En::liveCount($s['tenant']))->toBe(0);
});

test('RN-CALIF-29 CA-CALIF-020: con calif contratado y sin calificaciones la matrícula se anula', function (): void {
    $s = califEnrollmentScenario('calif-veto-free', contracted: true);

    califAnnul($s);

    expect(En::liveCount($s['tenant']))->toBe(0);
});

test('RN-CALIF-29 CA-CALIF-020: con una calificación viva la anulación da 409 has_dependents y la matrícula sigue', function (): void {
    $s = califEnrollmentScenario('calif-veto-graded', contracted: true);

    califGradeFor($s);

    $thrown = null;

    try {
        califAnnul($s);
    } catch (ApiException $e) {
        $thrown = $e;
    }

    expect($thrown?->status)->toBe(409)
        ->and($thrown->detailKey)->toBe('alum.conflict.has_dependents')
        ->and($thrown->errors['dependents'][0]['params']['dependents'])->toBe(['grades'])
        ->and(En::liveCount($s['tenant']))->toBe(1);
});
