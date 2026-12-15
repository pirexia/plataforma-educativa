<?php

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2 T1), asistencia.md §3.2 §8.2.1, RN-ACAD-175 (veto de anulación de matrícula con marcas vivas; la baja no
// se veta), RN-ACAD-176 (veto de borrado de un grupo con pases vivos), CA-ACAD-176, RN-CURSO-60 (solo si el módulo está
// contratado), INV-001, INV-004, INV-007, INV-015: los dos vetos que registra `asistencia` en el registro único de `alum` y en
// el de `acad`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('RN-ACAD-175 RN-ACAD-176 §8.2.1: asistencia registra en alum un único veto, de anulación, y en acad uno solo, de grupo; ambos son suyos (moduleCode asistencia)', function (): void {
    $enrollmentVetoes = array_values(array_filter(app(EnrollmentVetoRegistry::class)->all(), fn (EnrollmentVeto $v): bool => $v->moduleCode() === 'asistencia'));
    $structureVetoes = array_values(array_filter(app(StructureDeletionVetoRegistry::class)->all(), fn (StructureDeletionVeto $v): bool => $v->moduleCode() === 'asistencia'));

    expect($enrollmentVetoes)->toHaveCount(1)
        ->and($enrollmentVetoes[0]->appliesTo())->toBe(EnrollmentVetoCase::Annulment)
        ->and($structureVetoes)->toHaveCount(1)
        ->and($structureVetoes[0]->appliesTo())->toBe(StructureEntity::Group);
});

test('RN-ACAD-175 CA-ACAD-176: anular una matrícula con marcas vivas da 409 has_dependents y la matrícula sigue; con la baja se admite y las marcas se conservan; sin marcas, se anula', function (): void {
    $s = Att::world('att-veto-annul');
    [$e0, $e1] = $s['enrollments'];
    $roll = Att::roll($s, 'groupA', 'sessionP', '2026-11-02', [$e0, $e1]);
    Att::mark($s, $roll, $e0);
    $publicId = fn (int $id): string => Att::inTenant($s, fn () => DB::table('enrollments')->where('id', $id)->value('public_id'));

    $thrown = null;

    try {
        En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $publicId($e0)));
    } catch (ApiException $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(ApiException::class)
        ->and($thrown->status)->toBe(409)
        ->and($thrown->detailKey)->toBe('alum.conflict.has_dependents')
        ->and($thrown->errors['dependents'][0]['params']['dependents'])->toBe(['attendance_marks'])
        ->and(Att::inTenant($s, fn () => DB::table('enrollments')->where('id', $e0)->whereNull('deleted_at')->count()))->toBe(1);

    // La matrícula sin marcas (la del alumno que estaba presente) se anula sin veto.
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $publicId($e1)));
    expect(Att::inTenant($s, fn () => DB::table('enrollments')->where('id', $e1)->whereNull('deleted_at')->count()))->toBe(0);

    // La baja no es una anulación: se admite y la marca se conserva.
    $done = En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $publicId($e0), ['withdrawn_on' => '2026-11-10', 'withdrawal_reason' => 'traslado']));

    expect($done->status)->toBe('baja')
        ->and(Att::inTenant($s, fn () => AttendanceMark::query()->where('enrollment_id', $e0)->count()))->toBe(1);
});

test('RN-ACAD-175 INV-001 RN-CURSO-60: una marca de otro centro no veta la matrícula de este, ni el veto actúa si asistencia no está contratada en el centro', function (): void {
    $a = Att::world('att-veto-iso-a');
    $b = Att::world('att-veto-iso-b');
    Att::mark($b, Att::roll($b, 'groupA', 'sessionP', '2026-11-02', [$b['enrollments'][0]]), $b['enrollments'][0]);
    $idA = Att::inTenant($a, fn () => DB::table('enrollments')->where('id', $a['enrollments'][0])->value('public_id'));

    // Centro A: sin marcas propias, se anula aunque el centro B tenga marcas.
    En::as($a['tenant'], $a['admin'], fn () => app(EnrollmentService::class)->annul($a['admin'], $idA));
    expect(Att::inTenant($a, fn () => DB::table('enrollments')->where('id', $a['enrollments'][0])->whereNull('deleted_at')->count()))->toBe(0);

    // Centro C con marca de asistencia pero sin el módulo contratado (`RN-CURSO-60`): el veto no se ejecuta.
    $c = En::scenario('att-veto-iso-c');
    $enrollment = En::as($c['tenant'], $c['admin'], fn () => app(EnrollmentService::class)->create($c['admin'], En::body($c, 0)));
    En::as($c['tenant'], $c['admin'], function () use ($c, $enrollment): void {
        $roll = AttendanceRoll::create([
            'academic_year_id' => $c['year']->id, 'group_id' => $enrollment->group_id, 'roll_date' => '2026-11-02', 'taken_by' => $c['admin']->id,
            'roster_enrollment_ids' => [(int) $enrollment->id], 'roster_size' => 1,
        ]);
        AttendanceMark::create(['academic_year_id' => $roll->academic_year_id, 'roll_id' => $roll->id, 'enrollment_id' => $enrollment->id, 'mark_type' => 'falta']);
    });

    En::as($c['tenant'], $c['admin'], fn () => app(EnrollmentService::class)->annul($c['admin'], $enrollment->public_id));

    expect(En::liveCount($c['tenant']))->toBe(0);
});

test('RN-ACAD-176 CA-ACAD-176: un grupo con pases vivos no se borra (409 has_dependents con attendance_rolls); con el pase anulado se borra; una sesión del horario con pases sí se puede borrar', function (): void {
    $s = Att::world('att-veto-group');
    $post = fn (string $path, array $body): string => Tt::send($s['tenant'], $s['admin'], 'POST', $path, $body)->assertCreated()->json('public_id');
    $groupC = $post('/groups', ['course' => $s['api']['course'], 'code' => 'C', 'name' => 'Grupo C']);
    $groupCId = (int) Api::row($s['tenant'], 'groups', $groupC)->id;

    // Pase diario de un grupo sin matrículas (la lista guardada puede ser vacía, RN-ACAD-167).
    $roll = Att::as($s, fn () => AttendanceRoll::create([
        'academic_year_id' => $s['year']->id, 'group_id' => $groupCId, 'roll_date' => '2026-11-02', 'taken_by' => $s['admin']->id,
        'roster_enrollment_ids' => [], 'roster_size' => 0,
    ]));

    $response = Tt::send($s['tenant'], $s['admin'], 'DELETE', "/groups/{$groupC}")->assertStatus(409);

    expect($response->json('errors.dependents.0.code'))->toBe('acad.conflict.has_dependents')
        ->and($response->json('errors.dependents.0.params.dependents'))->toBe(['attendance_rolls'])
        ->and($response->json('errors.dependents.0.message'))->toContain('pases de lista')
        ->and(Api::row($s['tenant'], 'groups', $groupC)->deleted_at)->toBeNull();

    // Anulado el pase (borrado lógico), el grupo se borra: «vivo» = `deleted_at IS NULL`.
    Att::as($s, fn () => $roll->delete());
    Tt::send($s['tenant'], $s['admin'], 'DELETE', "/groups/{$groupC}")->assertNoContent();

    // `OPEN-ACAD-53` (recomendación): una sesión con pases se puede borrar; el pase conserva la referencia y la asignatura.
    $withSession = Att::roll($s, 'groupA', 'sessionP', '2026-11-09', [$s['enrollments'][0]]);
    $session = Att::inTenant($s, fn () => DB::table('timetable_sessions')->where('id', $s['ids']['sessionP'])->value('public_id'));
    $delete = Tt::send($s['tenant'], $s['admin'], 'DELETE', "/timetable-sessions/{$session}");

    expect($delete->status())->toBe(204)
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->where('id', $withSession->id)->whereNull('deleted_at')->value('timetable_session_id')))->toBe($s['ids']['sessionP'])
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->where('id', $withSession->id)->value('subject_id')))->toBe($s['ids']['mat']);
});
