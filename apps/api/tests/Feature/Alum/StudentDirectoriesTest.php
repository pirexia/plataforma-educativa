<?php

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\Models\Student;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Alum\Domain\StudentEnrollmentDirectory;
use App\Modules\FamUnit\Domain\StudentStageReader;
use App\Modules\FamUnit\Infrastructure\AbsentStudentStageReader;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-PRL-004, REQ-FAM-UNIT-005, REQ-ALUM-002 (1.14c-a T1): contratos `StudentDirectory`, `StudentEnrollmentDirectory`
// (`REQ-ALUM/funcional.md §7.2`), `EducationLevelDirectory` y el puerto de etapa `StudentStageReader` (`OPEN-ALUM-21` A).
// CA-PRL-043 (parte de contratos), RN-PRL-24 a, d, RN-PRL-32, INV-001, INV-007, INV-015: aislamiento y fallo en cerrado.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Escenario de matrículas con el alumno 0 matriculado (1ESO A, desde 2026-09-10) y los ids internos de las tres personas. */
function directoryScenario(string $slug): array
{
    $s = En::scenario($slug);
    En::as($s['tenant'], $s['admin'], fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s)));
    $s['ids'] = app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => array_map(
        static fn (array $student): int => (int) DB::table('students')->join('people', 'people.id', '=', 'students.person_id')
            ->where('students.public_id', $student['public_id'])->value('people.id'),
        $s['students'],
    ));

    return $s;
}

/** Los tres contratos para esas personas en esa fecha, con las instancias por petición reiniciadas. */
function directoryRead(array $s, array $personIds, string $day = '2026-11-02'): array
{
    return En::as($s['tenant'], $s['admin'], fn (): array => [
        'students' => app(StudentDirectory::class)->studentPersonIdsAmong($personIds),
        'enrollments' => app(StudentEnrollmentDirectory::class)->currentEnrollmentsFor($personIds, CarbonImmutable::parse($day)),
        'stages' => app(StudentStageReader::class)->stagesOn($personIds, CarbonImmutable::parse($day)),
        'portStudents' => app(StudentStageReader::class)->studentsAmong($personIds),
    ]);
}

test('CA-PRL-043 RN-PRL-24 a d: es alumno quien tiene faceta viva, con o sin matrícula; la matrícula y la etapa solo salen de la activa que cubre la fecha', function (): void {
    $s = directoryScenario('dir-vivo');
    $tutor = Fam::person($s['tenant'], 'Tutor', 'NoAlumno')->id;
    [$enrolled, $without, $removed] = $s['ids'];
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => Student::query()->where('person_id', $removed)->firstOrFail()->delete());

    $read = directoryRead($s, [$enrolled, $without, $removed, $tutor, 999999999]);

    expect($read['students'])->toEqualCanonicalizing([$enrolled, $without])
        ->and($read['portStudents'])->toEqualCanonicalizing([$enrolled, $without])
        ->and(array_keys($read['enrollments']))->toBe([$enrolled])
        ->and($read['stages'])->toBe([$enrolled => 'eso']);

    $current = $read['enrollments'][$enrolled];
    [$yearId, $courseId, $levelId, $groupId] = app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => [
        (int) $s['year']->id,
        (int) DB::table('courses')->where('public_id', $s['api']['course'])->value('id'),
        (int) DB::table('education_levels')->where('public_id', $s['api']['level'])->value('id'),
        (int) DB::table('groups')->where('public_id', $s['api']['group'])->value('id'),
    ]);

    expect([$current->academicYearId, $current->courseId, $current->educationLevelId, $current->groupId])->toBe([$yearId, $courseId, $levelId, $groupId]);

    $levels = En::as($s['tenant'], $s['admin'], fn () => app(EducationLevelDirectory::class)->findManyById([$levelId, $levelId, 999999999]));

    expect(array_keys($levels))->toBe([$levelId])
        ->and($levels[$levelId]->publicId)->toBe($s['api']['level'])
        ->and($levels[$levelId]->academicYearId)->toBe($yearId)
        ->and($levels[$levelId]->stage)->toBe('eso')
        ->and($levels[$levelId]->regime)->toBe('concertado');

    // La víspera de la matrícula, en verano (fuera del curso académico) y tras la baja no hay matrícula que cubra.
    foreach (['2026-09-09', '2027-07-15'] as $day) {
        $none = directoryRead($s, [$enrolled], $day);

        expect($none['students'])->toBe([$enrolled])->and($none['enrollments'])->toBe([])->and($none['stages'])->toBe([]);
    }

    expect(array_keys(directoryRead($s, [$enrolled], '2026-09-10')['enrollments']))->toBe([$enrolled])
        ->and(array_keys(directoryRead($s, [$enrolled], '2027-06-30')['enrollments']))->toBe([$enrolled]);

    app(TenantContext::class)->runFor($s['tenant']->id, function (): void {
        $enrollment = Enrollment::query()->firstOrFail();
        $enrollment->forceFill(['status' => 'baja', 'withdrawn_on' => '2026-10-01', 'withdrawal_reason' => 'traslado'])->save();
    });

    expect(directoryRead($s, [$enrolled])['enrollments'])->toBe([])->and(directoryRead($s, [$enrolled])['stages'])->toBe([]);
});

test('REQ-PRL §6 «Curso académico cerrado»: de un curso de solo lectura no sale etapa aunque sus fechas cubran el día', function (): void {
    $s = directoryScenario('dir-cerrado');
    En::closeYear($s, $s['year']);

    $read = directoryRead($s, [$s['ids'][0]]);

    expect($read['students'])->toBe([$s['ids'][0]])->and($read['stages'])->toBe([]);
});

test('CA-PRL-043 RMOD-009: con alum descontratado los tres contratos fallan en cerrado', function (): void {
    $s = directoryScenario('dir-modulo');
    Alum::disableModule($s['tenant']);

    expect(directoryRead($s, $s['ids']))->toBe(['students' => [], 'enrollments' => [], 'stages' => [], 'portStudents' => []]);
});

test('INV-001 RN-PRL-32: desde otro centro, las personas, matrículas y etapas del primero no existen', function (): void {
    $a = directoryScenario('dir-a');
    $b = directoryScenario('dir-b');
    $levelA = app(TenantContext::class)->runFor($a['tenant']->id, fn (): int => (int) DB::table('education_levels')->value('id'));

    expect(directoryRead($b, $a['ids']))->toBe(['students' => [], 'enrollments' => [], 'stages' => [], 'portStudents' => []])
        ->and(En::as($b['tenant'], $b['admin'], fn () => app(EducationLevelDirectory::class)->findManyById([$levelA])))->toBe([])
        ->and(directoryRead($a, $a['ids'])['students'])->toHaveCount(3);
});

test('ADR-094 D2 T4 REQ-PRL-004: studentPersonIds() devuelve solo facetas vivas del centro actual; con alum descontratado, [] (y el puerto ausente también)', function (): void {
    $s = directoryScenario('dir-universo');
    [$enrolled, $without, $removed] = $s['ids'];
    app(TenantContext::class)->runFor($s['tenant']->id, fn () => Student::query()->where('person_id', $removed)->firstOrFail()->delete());
    $other = directoryScenario('dir-universo-b');
    $tutor = Fam::person($s['tenant'], 'Tutor', 'NoAlumno')->id;

    $read = En::as($s['tenant'], $s['admin'], fn (): array => [
        'directory' => app(StudentDirectory::class)->livingStudentPersonIds(),
        'port' => app(StudentStageReader::class)->studentPersonIds(),
    ]);

    expect($read['directory'])->toEqualCanonicalizing([$enrolled, $without])
        ->and($read['port'])->toEqualCanonicalizing([$enrolled, $without])
        ->and($read['directory'])->not->toContain($tutor)->not->toContain($removed)
        ->and(array_intersect($read['port'], $other['ids']))->toBe([])
        ->and((new AbsentStudentStageReader)->studentPersonIds())->toBe([]);

    Alum::disableModule($s['tenant']);

    expect(En::as($s['tenant'], $s['admin'], fn (): array => [app(StudentDirectory::class)->livingStudentPersonIds(), app(StudentStageReader::class)->studentPersonIds()]))->toBe([[], []]);
});

test('REQ-INF-001 OPEN-INF-28 INV-001: EducationLevelDirectory resuelve public_id, da código y nombres y bloquea solo etapas vivas del centro, dentro de una transacción', function (): void {
    $a = directoryScenario('dir-etapa-a');
    $b = directoryScenario('dir-etapa-b');
    $row = app(TenantContext::class)->runFor($a['tenant']->id, fn (): object => DB::table('education_levels')->where('public_id', $a['api']['level'])->first());

    $read = En::as($a['tenant'], $a['admin'], function () use ($a): array {
        $directory = app(EducationLevelDirectory::class);
        $found = $directory->findByPublicId($a['api']['level']);

        return [$found, $directory->findManyById([$found->id])[$found->id], DB::transaction(fn () => $directory->lockAliveForShare($found->id))];
    });

    foreach ($read as $level) {
        expect([$level->id, $level->publicId, $level->code])->toBe([(int) $row->id, $row->public_id, $row->code])
            ->and($level->nameTranslations)->toBe(json_decode($row->name_translations, true))
            ->and($level->nameTranslations)->not->toBeEmpty();
    }

    $foreign = En::as($b['tenant'], $b['admin'], fn (): array => [
        app(EducationLevelDirectory::class)->findByPublicId($a['api']['level']),
        DB::transaction(fn () => app(EducationLevelDirectory::class)->lockAliveForShare((int) $row->id)),
    ]);

    expect($foreign)->toBe([null, null]);
});

test('OPEN-CALIF-31 CA-CALIF-049 INV-001: personIdOfStudent solo resuelve la ficha viva del centro actual; borrada, ajena, desconocida o sin alum, null', function (): void {
    $a = directoryScenario('dir-ficha-a');
    $b = directoryScenario('dir-ficha-b');
    [$enrolled, $without] = $a['ids'];
    [$first, $second, $third] = array_map(static fn (array $s): string => $s['public_id'], $a['students']);
    En::as($a['tenant'], $a['admin'], fn () => Student::query()->where('public_id', $third)->firstOrFail()->delete());
    $read = fn (array $s, string $publicId): ?int => En::as($s['tenant'], $s['admin'], fn (): ?int => app(StudentDirectory::class)->personIdOfStudent($publicId));

    expect([$read($a, $first), $read($a, $second), $read($a, $third), $read($a, '01ZZZZZZZZZZZZZZZZZZZZZZZZ'), $read($b, $first)])
        ->toBe([$enrolled, $without, null, null, null]);

    Alum::disableModule($a['tenant']);

    expect($read($a, $first))->toBeNull();
});
