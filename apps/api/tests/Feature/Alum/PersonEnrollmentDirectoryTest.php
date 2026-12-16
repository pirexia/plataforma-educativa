<?php

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;

// REQ-ACAD-003 (1.13-b T1), REQ-ALUM-002, asistencia.md §8.2 y §8.2.1 («matrículas por persona»), RN-ACAD-182, RN-ACAD-175,
// INV-001, INV-007, INV-015: `PersonEnrollmentDirectory`, interfaz de solo lectura y aditiva de `alum`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function personEnroll(array $s, int $student, array $overrides = []): Enrollment
{
    return En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, $student, $overrides)));
}

/** Id de persona del alumno `$i` del escenario. */
function personOfStudent(array $s, int $i): int
{
    return Alum::personId($s['tenant'], $s['students'][$i]['person']['public_id']);
}

/**
 * @param  list<int>  $persons
 * @return array<int, list<int>> ids de matrícula por persona
 */
function enrollmentIdsOfPersons(array $s, array $persons, ?int $year = null): array
{
    $result = En::as($s['tenant'], $s['admin'], fn () => app(PersonEnrollmentDirectory::class)->enrollmentsOfPersons($persons, $year));

    return array_map(static fn (array $entries): array => array_map(static fn ($e): int => $e->enrollmentId, $entries), $result);
}

test('RN-ACAD-182 §8.2.1: enrollmentsOfPersons devuelve las matrículas vivas de cada persona (id, public_id y persona), de cualquier estado; la anulada no figura y quien no tiene matrículas no aparece', function (): void {
    $s = En::scenario('pen-main');
    $e0 = personEnroll($s, 0);
    $e1 = personEnroll($s, 1, ['group' => $s['groupB']]);
    $p0 = personOfStudent($s, 0);
    $p1 = personOfStudent($s, 1);
    $p2 = personOfStudent($s, 2);

    $entries = En::as($s['tenant'], $s['admin'], fn () => app(PersonEnrollmentDirectory::class)->enrollmentsOfPersons([$p0, $p1, $p2]));

    expect(array_keys($entries))->toBe([$p0, $p1])
        ->and($entries[$p0])->toHaveCount(1)
        ->and($entries[$p0][0]->enrollmentId)->toBe((int) $e0->id)
        ->and($entries[$p0][0]->publicId)->toBe($e0->public_id)
        ->and($entries[$p0][0]->studentPersonId)->toBe($p0)
        ->and($entries[$p1][0]->enrollmentId)->toBe((int) $e1->id);

    // Dada de baja (no anulada): se conserva, sus marcas siguen siendo de la familia (`RN-ACAD-175`).
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->withdraw($s['admin'], $e0->public_id, ['withdrawn_on' => '2026-11-10', 'withdrawal_reason' => 'traslado']));
    expect(enrollmentIdsOfPersons($s, [$p0]))->toBe([$p0 => [(int) $e0->id]]);

    // Anulada (borrado lógico): ya no figura.
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->annul($s['admin'], $e1->public_id));
    expect(enrollmentIdsOfPersons($s, [$p1]))->toBe([]);
});

test('§8.2.1: enrollmentsOfPersons filtra por curso académico y una lista vacía no consulta ni devuelve nada', function (): void {
    $s = En::scenario('pen-year');
    $e0 = personEnroll($s, 0);
    $p0 = personOfStudent($s, 0);
    $yearId = (int) $s['year']->id;

    expect(enrollmentIdsOfPersons($s, [$p0], $yearId))->toBe([$p0 => [(int) $e0->id]])
        ->and(enrollmentIdsOfPersons($s, [$p0], $yearId + 999))->toBe([])
        ->and(enrollmentIdsOfPersons($s, []))->toBe([]);
});

test('INV-001 RN-ACAD-182: enrollmentsOfPersons no devuelve matrículas de otro centro, aunque se pida el id de persona', function (): void {
    $a = En::scenario('pen-iso-a');
    personEnroll($a, 0);
    $pa = personOfStudent($a, 0);
    $b = En::scenario('pen-iso-b');

    expect(enrollmentIdsOfPersons($b, [$pa]))->toBe([])
        ->and(enrollmentIdsOfPersons($a, [$pa]))->not->toBe([]);
});

test('RN-ACAD-182 INV-007: con el módulo alum no contratado, enrollmentsOfPersons falla en cerrado y devuelve vacío', function (): void {
    $s = En::scenario('pen-off');
    personEnroll($s, 0);
    $p0 = personOfStudent($s, 0);

    Alum::disableModule($s['tenant']);

    expect(enrollmentIdsOfPersons($s, [$p0]))->toBe([]);
});

test('§8.2.1: una consulta por llamada a matrículas con independencia del número de personas (sin N+1)', function (): void {
    $s = En::scenario('pen-n1');

    foreach ([0, 1, 2] as $i) {
        personEnroll($s, $i);
    }

    $persons = array_map(fn (int $i): int => personOfStudent($s, $i), [0, 1, 2]);
    $count = 0;

    En::as($s['tenant'], $s['admin'], function () use ($persons, &$count): void {
        DB::listen(function ($q) use (&$count): void {
            if (str_contains($q->sql, 'from "enrollments"')) {
                $count++;
            }
        });
        app(PersonEnrollmentDirectory::class)->enrollmentsOfPersons($persons);
    });

    expect($count)->toBe(1);
});
