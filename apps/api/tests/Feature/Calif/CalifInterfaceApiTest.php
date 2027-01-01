<?php

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-001 (1.16-d1), interfaz-1.16-d.md §3 (H1 a H5, `OPEN-CALIF-51` = A); CA-CALIF-174 (parte de API);
// RN-CALIF-09, -26, -34, -35, -37; INV-001, INV-002, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> mundo con 2B cursando también LEN, evaluaciones A y B abiertas */
function califInterfaceWorld(string $slug): array
{
    $s = Calif::world($slug);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/subjects", ['subjects' => [$s['api']['subject'], $s['len']]])->assertOk();
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $s['mat'] = $s['api']['subject'];
    $s['evaluation'] = ['A' => $s['evaluations']['A']->public_id, 'B' => $s['evaluations']['B']->public_id];

    return $s;
}

/** Usuario con los permisos de uno o varios roles sembrados (`permisos.md §4`), como roles propios. */
function califActor(array $s, string $local, array $roles): object
{
    $seeded = [
        'docente' => ['evaluacion.leer' => 'clase', 'calificacion.leer' => 'clase', 'calificacion.actualizar' => 'clase'],
        'tutor' => ['evaluacion.leer' => 'grupo', 'calificacion.leer' => 'grupo', 'evaluacion.aprobar' => 'grupo'],
        'direccion' => ['evaluacion.leer' => 'todos', 'calificacion.leer' => 'todos', 'evaluacion.aprobar' => 'todos'],
        'secretaria' => ['evaluacion.leer' => 'todos', 'calificacion.leer' => 'todos'],
        'solo_evaluacion' => ['evaluacion.leer' => 'todos'],
    ];

    return Fam::userWithRoles($s['tenant'], $s['admin'], $local, collect($roles)->mapWithKeys(
        static fn (string $role): array => [$role => array_map(static fn (string $scope): array => ['allow', $scope], $seeded[$role])],
    )->all());
}

/** @return array<string, array{readable: bool, writable: bool}> por código de asignatura */
function califSubjectFlags(array $detail): array
{
    return collect($detail['subjects'])->mapWithKeys(
        static fn (array $x): array => [$x['code'] => ['readable' => $x['readable'], 'writable' => $x['writable']]],
    )->all();
}

test('CA-CALIF-174 RN-CALIF-09 RN-CALIF-34 INV-002: readable, writable y can_approve coinciden con la rejilla, el PUT y el cierre para cada actor', function (): void {
    $s = califInterfaceWorld('calif-iface-flags');
    $none = ['readable' => false, 'writable' => false];
    $read = ['readable' => true, 'writable' => false];
    $all = ['readable' => true, 'writable' => true];

    $docente = califActor($s, 'docente', ['docente']);
    $tutor = califActor($s, 'tutora', ['tutor']);
    $ambos = califActor($s, 'ambos', ['docente', 'tutor']);
    $direccion = califActor($s, 'direccion', ['direccion']);
    $secretaria = califActor($s, 'secretaria', ['secretaria']);
    $solo = califActor($s, 'soloeval', ['solo_evaluacion']);
    Tt::postAssignment($s['tenant'], $s['admin'], $docente, $s['api']['group'], $s['mat'])->assertCreated();
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id, $ambos->public_id]])->assertOk();
    Tt::postAssignment($s['tenant'], $s['admin'], $ambos, $s['groupB'], $s['len'])->assertCreated();

    // [can_approve, asignaturas] por evaluación; `null`: el actor no ve la evaluación.
    $expected = [
        'admin' => [$s['admin'], ['A' => [true, ['MAT' => $all, 'LEN' => $all]], 'B' => [true, ['MAT' => $all, 'LEN' => $all]]]],
        'docente' => [$docente, ['A' => [false, ['MAT' => $all, 'LEN' => $none]], 'B' => null]],
        'tutor' => [$tutor, ['A' => [true, ['MAT' => $read, 'LEN' => $read]], 'B' => null]],
        'docente y tutor' => [$ambos, ['A' => [true, ['MAT' => $read, 'LEN' => $read]], 'B' => [false, ['MAT' => $read, 'LEN' => $all]]]],
        'direccion' => [$direccion, ['A' => [true, ['MAT' => $read, 'LEN' => $read]], 'B' => [true, ['MAT' => $read, 'LEN' => $read]]]],
        'secretaria' => [$secretaria, ['A' => [false, ['MAT' => $read, 'LEN' => $read]], 'B' => [false, ['MAT' => $read, 'LEN' => $read]]]],
        'solo evaluacion' => [$solo, ['A' => [false, ['MAT' => $none, 'LEN' => $none]], 'B' => [false, ['MAT' => $none, 'LEN' => $none]]]],
    ];
    $subjects = ['MAT' => $s['mat'], 'LEN' => $s['len']];
    $writes = [];

    foreach ($expected as $label => [$user, $evaluations]) {
        $listed = collect(Calif::send($s, 'GET', '/group-evaluations', [], $user)->assertOk()->json('data'))->keyBy('public_id');

        foreach ($evaluations as $key => $want) {
            $id = $s['evaluation'][$key];
            $detail = Calif::send($s, 'GET', "/group-evaluations/{$id}", [], $user);

            if ($want === null) {
                $detail->assertNotFound();
                expect($listed->has($id))->toBeFalse("{$label} {$key}");

                continue;
            }

            [$canApprove, $flags] = $want;
            $detail->assertOk();
            expect($detail->json('can_approve'))->toBe($canApprove, "{$label} {$key}")
                ->and($listed[$id]['can_approve'])->toBe($canApprove, "{$label} {$key}")
                ->and(califSubjectFlags($detail->json()))->toBe($flags, "{$label} {$key}");

            // El cierre sin confirmar, con pendientes, no escribe: `409` si lo admitiría; `403` o `404` si no.
            $closure = Calif::send($s, 'POST', "/group-evaluations/{$id}/closure", [], $user);
            expect($closure->status() === 409)->toBe($canApprove, "cierre {$label} {$key}: {$closure->status()}")
                ->and($closure->status())->toBeIn([409, 403, 404]);

            foreach ($flags as $code => $flag) {
                $grid = Calif::send($s, 'GET', "/group-evaluations/{$id}/grades?subject={$subjects[$code]}", [], $user);
                $seen = $grid->status() === 200 && collect($grid->json('data.subjects'))->contains('public_id', $subjects[$code]);
                expect($seen)->toBe($flag['readable'], "lectura {$label} {$key} {$code}");
                $writes[] = [$label, $user, $key, $code, $flag['writable']];
            }
        }
    }

    // Las escrituras al final: no cambian lo comprobado arriba.
    foreach ($writes as [$label, $user, $key, $code, $writable]) {
        $enrollment = $s['matricula'][$key === 'A' ? 0 : 2];
        $put = Calif::send($s, 'PUT', "/group-evaluations/{$s['evaluation'][$key]}/subjects/{$subjects[$code]}/grades", ['grades' => [['enrollment' => $enrollment, 'value' => '5']]], $user);
        expect($put->status() === 200)->toBe($writable, "escritura {$label} {$key} {$code}: {$put->status()}")
            ->and($put->status())->toBeIn([200, 403, 404]);
    }
});

test('CA-CALIF-174 RN-CALIF-26 RN-CALIF-35: con unidad_familiar, readable solo cuando la rejilla daría la fila de su alumno', function (): void {
    $s = califInterfaceWorld('calif-iface-family');
    Calif::grades($s);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $user = Fam::userWithRoles($s['tenant'], $s['admin'], 'familia', ['mixto' => [
        'evaluacion.leer' => ['allow', 'todos'], 'calificacion.leer' => ['allow', 'unidad_familiar'],
        'familia.leer' => ['allow', 'unidad_familiar'], 'vinculo_tutor.leer' => ['allow', 'unidad_familiar'],
    ]]);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $user, $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated();
    $readable = fn (string $key): array => array_column(Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation'][$key]}", [], $user)->assertOk()->json('subjects'), 'readable');

    expect($readable('A'))->toBe([false, false]);

    foreach (['A', 'B'] as $key) {
        Calif::as($s, fn (): bool => $s['evaluations'][$key]->fill([
            'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id, 'published_at' => now(), 'published_by' => $s['admin']->id,
        ])->save());
    }

    expect($readable('A'))->toBe([true, true])
        ->and($readable('B'))->toBe([false, false]);
    Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['B']}/grades", [], $user)->assertNotFound();
});

test('REQ-CALIF-001 interfaz-1.16-d.md H1 H3: listado, detalle y apertura dan nombre y tipo de período, nombre de grupo y can_approve, sin cambiar los campos anteriores', function (): void {
    $s = califInterfaceWorld('calif-iface-names');
    $keys = ['public_id', 'academic_year', 'evaluation_period', 'evaluation_period_name', 'evaluation_period_kind', 'group', 'group_name', 'can_approve', 'competencies_available', 'can_issue_report_cards', 'can_validate_report_cards', 'status', 'closed_at', 'published_at', 'created_at', 'updated_at'];
    $groupName = Calif::send($s, 'GET', "/groups/{$s['api']['group']}")->assertOk()->json('name');

    $row = collect(Calif::send($s, 'GET', '/group-evaluations')->assertOk()->json('data'))->firstWhere('public_id', $s['evaluation']['A']);
    $detail = Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}")->assertOk()->json();
    $opened = collect(Calif::send($s, 'POST', "/evaluation-periods/{$s['period']->public_id}/group-evaluations", ['groups' => [$s['api']['group']]])->assertOk()->json('data'))->first();

    expect(array_keys($row))->toBe($keys)
        ->and(array_keys($detail))->toBe([...$keys, 'subjects'])
        ->and(array_keys($opened))->toBe($keys);

    foreach ([$row, $detail, $opened] as $data) {
        expect($data)->toMatchArray([
            'evaluation_period' => $s['period']->public_id, 'evaluation_period_name' => 'Evaluación final', 'evaluation_period_kind' => 'final',
            'group' => $s['api']['group'], 'group_name' => $groupName, 'can_approve' => true,
        ]);
    }

    expect($groupName)->toBeString()->not->toBe('');
});

test('CA-CALIF-174: el número de consultas del listado no crece con las filas', function (): void {
    $s = califInterfaceWorld('calif-iface-queries');
    $tutor = califActor($s, 'tutora', ['tutor']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    Calif::as($s, function () use ($s): void {
        $period = Calif::period($s, ['kind' => 'extraordinaria', 'position' => 2]);

        foreach (['groupA', 'groupB'] as $group) {
            GroupEvaluation::create(['academic_year_id' => $s['year']->id, 'evaluation_period_id' => $period->id, 'group_id' => $s['ids'][$group]]);
        }
    });

    foreach ([$s['admin'], $tutor] as $user) {
        $queries = function (int $perPage) use ($s, $user): int {
            app()->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Calif::send($s, 'GET', "/group-evaluations?per_page={$perPage}", [], $user)->assertOk()->assertJsonCount($perPage, 'data');
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $queries(1);

        expect($queries(4))->toBe($queries(1));
    }
});

test('RN-CALIF-37 interfaz-1.16-d.md H5: la fila de una baja con notas sale con enrollment_active falso en la rejilla y en los elementos', function (): void {
    $s = califInterfaceWorld('calif-iface-gone');
    Calif::grades($s);
    Calif::component($s, 'A', 'mat', $s['enrollments'][0]);
    Alum::call($s['tenant'], $s['admin'], 'post', "/enrollments/{$s['matricula'][0]}/withdrawal", ['withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado'])->assertOk();

    $grid = Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/grades")->assertOk()->json('data.enrollments');
    $components = Calif::send($s, 'GET', "/group-evaluations/{$s['evaluation']['A']}/subjects/{$s['mat']}/components")->assertOk()->json('data.rows');
    $expected = [$s['matricula'][0] => false, $s['matricula'][1] => true];

    expect(collect($grid)->pluck('enrollment_active', 'enrollment')->all())->toEqual($expected)
        ->and(collect($components)->pluck('enrollment_active', 'enrollment')->all())->toEqual($expected);
});

test('REQ-CALIF-003 interfaz-1.16-d.md H4: el historial da código de curso y nombres de período, grupo y asignatura', function (): void {
    $s = califInterfaceWorld('calif-iface-record');
    Calif::grades($s);
    Calif::as($s, fn (): bool => $s['evaluations']['A']->fill(['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id])->save());
    $student = Calif::send($s, 'GET', "/enrollments/{$s['matricula'][0]}")->assertOk()->json('student.public_id');
    $groupName = Calif::send($s, 'GET', "/groups/{$s['api']['group']}")->assertOk()->json('name');

    $year = Calif::send($s, 'GET', "/students/{$student}/academic-record")->assertOk()->json('data.academic_years.0');
    $evaluation = $year['enrollments'][0]['evaluations'][0];

    expect($year['academic_year_code'])->toBe($s['year']->code)
        ->and($evaluation)->toMatchArray([
            'evaluation_period' => $s['period']->public_id, 'evaluation_period_name' => 'Evaluación final', 'evaluation_period_kind' => 'final',
            'group' => $s['api']['group'], 'group_name' => $groupName,
        ])
        ->and(collect($evaluation['grades'])->map(fn (array $c): array => [$c['subject'], $c['subject_code'], $c['subject_name']])->all())
        ->toContain([$s['len'], 'LEN', 'Lengua'])
        ->and(array_column($evaluation['grades'], 'subject_code'))->toBe(['LEN', 'MAT']);
});
