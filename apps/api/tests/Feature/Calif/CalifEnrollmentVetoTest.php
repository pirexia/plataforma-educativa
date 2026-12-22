<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumEnrollmentHelpers as En;

// REQ-CALIF-001 (1.16-a T1), RN-CALIF-29, CA-CALIF-020, RN-CURSO-60, INV-001, INV-004, INV-015: el veto de `calif` en el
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

function califAnnul(array $s): void
{
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $s['enrollment']->public_id));
}

test('RN-CALIF-29: calif registra en alum un único veto, de anulación', function (): void {
    $vetoes = array_values(array_filter(app(EnrollmentVetoRegistry::class)->all(), fn (EnrollmentVeto $v): bool => $v->moduleCode() === 'calif'));

    expect($vetoes)->toHaveCount(1)
        ->and($vetoes[0]->appliesTo())->toBe(EnrollmentVetoCase::Annulment);
});

test('RN-CALIF-29 RN-CURSO-60: con calif no contratado el veto no se ejecuta y la matrícula se anula', function (): void {
    $s = califEnrollmentScenario('calif-veto-off', contracted: false);

    califAnnul($s);

    expect(En::liveCount($s['tenant']))->toBe(0);
});

// T2: verde al crear la tabla
test('RN-CALIF-29 CA-CALIF-020: con calif contratado y sin calificaciones la matrícula se anula', function (): void {
    $s = califEnrollmentScenario('calif-veto-free', contracted: true);

    califAnnul($s);

    expect(En::liveCount($s['tenant']))->toBe(0);
});

// T2: verde al crear la tabla
test('RN-CALIF-29 CA-CALIF-020: con una calificación viva la anulación da 409 has_dependents y la matrícula sigue', function (): void {
    $s = califEnrollmentScenario('calif-veto-graded', contracted: true);

    // T2: completar la calificación con sus padres (evaluación de grupo y escala) al existir el esquema.
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::table('grades')->insert([
        'tenant_id' => $s['tenant']->id,
        'academic_year_id' => $s['year']->id,
        'enrollment_id' => $s['enrollment']->id,
        'comment' => 'Calificación de prueba',
    ]));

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
