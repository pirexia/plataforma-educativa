<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-003 (1.16-b T3), api.md §3 y §3.1; RN-CALIF-05, -08, -26; funcional.md §14.2 (P12); CA-CALIF-038, -039, -042,
// -043, -049; INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Mundo con las cuatro notas de prueba (MAT y LEN del alumno 0 y MAT del 1 en 2A; MAT del 2 en 2B), las evaluaciones
 * abiertas, el `public_id` de la ficha de cada alumno y un tutor legal del alumno 0.
 *
 * @return array<string, mixed>
 */
function califRecordWorld(string $slug): array
{
    $s = Calif::world($slug);
    Calif::grades($s);
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $s['matricula'] = array_map(static fn (int $id): string => $entries[$id]->publicId, $s['enrollments']);
    $s['ficha'] = array_map(static fn (array $student): string => $student['public_id'], $s['students']);
    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $s['guardian'] = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor0', ['calificacion.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $s['guardian'], $unit)->assertCreated()->json('public_id');
    $s['link'] = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');

    return $s;
}

/** Segundo curso académico (en planificación) con matrícula, evaluación cerrada y una nota del alumno 0. Devuelve su `public_id`. */
function califRecordSecondYear(array $s): string
{
    ['year' => $year, 'api' => $api] = En::planningYear($s);
    $id = fn (string $table, string $publicId): int => (int) Alum::row($s['tenant'], $table, $publicId)->id;
    $group = Calif::send($s, 'POST', '/groups', ['course' => $api['course'], 'code' => 'Z', 'name' => 'Grupo Z'])->assertCreated()->json('public_id');
    Calif::send($s, 'PUT', "/groups/{$group}/subjects", ['subjects' => [$api['subject']]])->assertOk();
    $scale = Calif::send($s, 'POST', '/grading-scales', Scales::numeric($year->public_id, ['code' => 'NUM2']))->assertCreated()->json('public_id');
    $enrollment = Calif::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], [
        'student' => $s['ficha'][0], 'academic_year' => $year->public_id, 'course' => $api['course'], 'group' => $group, 'enrolled_on' => '2027-09-10',
    ]));
    $level = $id('education_levels', $api['level']);
    $scaleId = $id('grading_scales', $scale);
    $groupId = $id('groups', $group);
    $subjectId = $id('subjects', $api['subject']);

    Calif::as($s, function () use ($s, $year, $level, $scaleId, $groupId, $subjectId, $enrollment): void {
        GradingScaleAssignment::create(['academic_year_id' => $year->id, 'education_level_id' => $level, 'subject_id' => null, 'grading_scale_id' => $scaleId]);
        $period = Calif::period($s, ['academic_year_id' => $year->id, 'education_level_id' => $level]);
        $evaluation = GroupEvaluation::create(['academic_year_id' => $year->id, 'evaluation_period_id' => $period->id, 'group_id' => $groupId]);
        Grade::create([
            'academic_year_id' => $year->id, 'group_evaluation_id' => $evaluation->id, 'enrollment_id' => (int) $enrollment->id,
            'subject_id' => $subjectId, 'grading_scale_id' => $scaleId, 'numeric_value' => '8.00',
        ]);
        $evaluation->fill(['status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id])->save();
    });

    return $year->public_id;
}

function califRecordClose(array $s, string $key = 'A', bool $published = false): void
{
    Calif::as($s, fn (): bool => $s['evaluations'][$key]->fill([
        'status' => 'cerrada', 'closed_at' => now(), 'closed_by' => $s['admin']->id,
        'published_at' => $published ? now() : null, 'published_by' => $published ? $s['admin']->id : null,
    ])->save());
}

function califRecord(array $s, int $student, ?object $user = null, string $query = ''): TestResponse
{
    return Calif::send($s, 'GET', "/students/{$s['ficha'][$student]}/academic-record{$query}", [], $user);
}

/** @return list<string> `public_id` de las asignaturas de todas las celdas, en orden */
function califRecordSubjects(TestResponse $response): array
{
    return collect($response->assertOk()->json('data.academic_years'))
        ->flatMap(fn (array $y): array => $y['enrollments'])
        ->flatMap(fn (array $e): array => $e['evaluations'])
        ->flatMap(fn (array $v): array => $v['grades'])
        ->pluck('subject')->all();
}

test('CA-CALIF-038 CA-CALIF-039 RN-CALIF-26: la familia no ve nada hasta publicar; después, solo lo de su hijo, sin published_at; revocado el vínculo, 404', function (): void {
    $s = califRecordWorld('calif-record-family');
    $mat = $s['api']['subject'];

    califRecord($s, 0, $s['guardian'])->assertOk()->assertJsonPath('data.student', $s['ficha'][0])->assertJsonPath('data.academic_years', []);
    califRecordClose($s, 'A');
    califRecord($s, 0, $s['guardian'])->assertOk()->assertJsonPath('data.academic_years', []);

    califRecordClose($s, 'A', true);
    califRecordClose($s, 'B', true);
    $seen = califRecord($s, 0, $s['guardian']);
    expect(califRecordSubjects($seen))->toEqualCanonicalizing([$mat, $s['len']])
        ->and($seen->json('data.academic_years.0.academic_year'))->toBe($s['year']->public_id)
        ->and($seen->json('data.academic_years.0.enrollments.0.enrollment'))->toBe($s['matricula'][0])
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0.group_evaluation'))->toBe($s['evaluations']['A']->public_id)
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0.group'))->toBe($s['api']['group'])
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0.evaluation_period'))->toBe($s['period']->public_id)
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0'))->not->toHaveKey('published_at')
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0.grades.0'))->not->toHaveKey('calculated_value')
        ->and($seen->json('data.academic_years.0.enrollments.0.evaluations.0.grades.0.value'))->toBe('7.50');

    // Otro alumno del grupo: como si no existiera.
    califRecord($s, 1, $s['guardian'])->assertNotFound();
    califRecord($s, 2, $s['guardian'])->assertNotFound();

    Tt::send($s['tenant'], $s['admin'], 'POST', "/guardian-links/{$s['link']}/revocation", ['reason' => 'resolucion_judicial'])->assertSuccessful();
    califRecord($s, 0, $s['guardian'])->assertNotFound();
});

test('CA-CALIF-043 RN-CALIF-05: el docente solo ve sus asignaturas, la tutora todas las de su grupo y el ajeno es 404; la abierta no aparece', function (): void {
    $s = califRecordWorld('calif-record-staff');
    ['p' => $p, 'q' => $q, 'r' => $r] = $s['users'];
    $mat = $s['api']['subject'];

    // Alcanzable con la evaluación abierta: 200 sin nada.
    califRecord($s, 0, $p)->assertOk()->assertJsonPath('data.academic_years', []);
    califRecordClose($s, 'A');

    $asP = califRecord($s, 0, $p);
    expect(califRecordSubjects($asP))->toBe([$mat])
        ->and($asP->json('data.academic_years.0.enrollments.0.evaluations.0'))->toHaveKey('published_at')
        ->and(califRecordSubjects(califRecord($s, 0, $q)))->toBe([$s['len']]);
    califRecord($s, 0, $r)->assertNotFound();
    califRecord($s, 2, $p)->assertNotFound();

    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['calificacion.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();
    expect(califRecordSubjects(califRecord($s, 0, $tutor)))->toEqualCanonicalizing([$mat, $s['len']]);
    califRecord($s, 2, $tutor)->assertNotFound();

    expect(califRecordSubjects(califRecord($s, 0)))->toEqualCanonicalizing([$mat, $s['len']]);
});

test('CA-CALIF-049 funcional.md §14.2 P12 RN-CALIF-08: sin alcance, 404 idéntico al inexistente y sin lectura; un 200 deja una sola fila sin valores', function (): void {
    $s = califRecordWorld('calif-record-audit');
    $reads = fn (): int => Scales::audit($s['tenant'], 'person', 'read')->count();
    $nobody = Alum::userWithScopes($s['tenant'], $s['admin'], 'sinclase', ['calificacion.leer' => 'clase']);
    $group = Alum::userWithScopes($s['tenant'], $s['admin'], 'singrupo', ['calificacion.leer' => 'grupo']);
    $without = Alum::userWithScopes($s['tenant'], $s['admin'], 'sinpermiso', ['evaluacion.leer' => 'todos']);
    califRecordClose($s, 'A');
    $before = $reads();

    $denied = califRecord($s, 0, $nobody)->assertNotFound();
    califRecord($s, 0, $group)->assertNotFound();
    $missing = Calif::send($s, 'GET', '/students/01ZZZZZZZZZZZZZZZZZZZZZZZZ/academic-record')->assertNotFound();
    expect(collect($denied->json())->only(['type', 'title', 'status', 'detail'])->all())->toBe(collect($missing->json())->only(['type', 'title', 'status', 'detail'])->all())
        ->and($reads())->toBe($before);
    califRecord($s, 0, $without)->assertForbidden();
    expect($reads())->toBe($before);

    califRecord($s, 0, $s['users']['p'])->assertOk();
    $rows = Scales::audit($s['tenant'], 'person', 'read');
    expect($rows->count())->toBe($before + 1)
        ->and(json_encode($rows->last()))->not->toContain('7.50')
        ->and(json_encode($rows->last()))->toContain('gestion');
});

test('CA-CALIF-042 OPEN-CALIF-18: un curso cerrado solo entra con curso_historico.leer; pedido expresamente sin él, 404', function (): void {
    $s = califRecordWorld('calif-record-closed');
    califRecordClose($s, 'A');
    $all = Alum::userWithScopes($s['tenant'], $s['admin'], 'lector', ['calificacion.leer' => 'todos']);

    // Segundo curso académico, activo, con su propia matrícula, evaluación y nota del alumno 0.
    $second = califRecordSecondYear($s);
    Calif::as($s, fn (): int => DB::table('academic_years')->where('id', $s['year']->id)->update(['status' => 'cerrado']));

    $limited = califRecord($s, 0, $all)->assertOk();
    expect($limited->json('data.academic_years.*.academic_year'))->toBe([$second]);
    califRecord($s, 0, $all, "?academic_year={$s['year']->public_id}")->assertNotFound();
    califRecord($s, 0, $all, '?academic_year=01ZZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();

    $full = califRecord($s, 0)->assertOk();
    expect($full->json('data.academic_years.*.academic_year'))->toBe([$second, $s['year']->public_id])
        ->and(califRecord($s, 0, null, "?academic_year={$s['year']->public_id}")->assertOk()->json('data.academic_years.*.academic_year'))->toBe([$s['year']->public_id]);
});

test('INV-001 CA-CALIF-043: la ficha de otro centro es 404 y con alum descontratado el directorio no resuelve', function (): void {
    $a = califRecordWorld('calif-record-iso-a');
    $b = califRecordWorld('calif-record-iso-b');
    califRecordClose($a, 'A', true);

    Calif::send($b, 'GET', "/students/{$a['ficha'][0]}/academic-record")->assertNotFound();
    expect(califRecordSubjects(califRecord($a, 0)))->toHaveCount(2);
});
