<?php

use App\Modules\Acad\Domain\Models\Group;
use App\Modules\Acad\Domain\Models\GroupSubject;
use App\Modules\Acad\Domain\Models\Subject;
use App\Modules\Acad\Domain\Models\TimetableSession;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;

// REQ-ACAD-003 (1.13-a1), asistencia.md §8.2 y §12, RN-ACAD-165, RN-ACAD-177, RN-ACAD-180, RN-ACAD-98, CA-ACAD-114,
// INV-001, INV-007, INV-015: `TeachingMembership::classPairsFor` y `TimetableSessionDirectory`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Lunes dentro del curso académico de prueba (2026-09-01 a 2027-06-30). */
const TSD_MONDAY = '2026-11-02';

test('CA-ACAD-114 RN-ACAD-98 RN-ACAD-180: classPairsFor devuelve los pares (grupo, asignatura) de asignaciones vivas del curso, con el subgrupo proyectado sobre su grupo; las tutorías, las borradas y otro curso no cuentan', function (): void {
    $s = Tt::scenario('cp-114');
    $tenant = $s['tenant'];
    $admin = $s['admin'];
    $user = $s['t1'];

    $post = fn (string $path, array $body) => Tt::send($tenant, $admin, 'POST', $path, $body)->assertCreated()->json('public_id');
    $lengua = $post('/subjects', ['course' => $s['api']['course'], 'code' => 'LEN', 'name_translations' => ['es-ES' => 'Lengua']]);
    $groupA = $s['api']['group'];
    $groupB = $post('/groups', ['course' => $s['api']['course'], 'code' => 'B', 'name' => 'B']);
    $groupC = $post('/groups', ['course' => $s['api']['course'], 'code' => 'C', 'name' => 'C']);
    $d1 = $post("/groups/{$groupC}/subgroups", ['code' => 'D1', 'name' => 'D1']);
    $groupD = $post('/groups', ['course' => $s['api']['course'], 'code' => 'D', 'name' => 'D']);
    foreach ([$groupB => [$s['api']['subject']], $groupC => [$lengua], $groupD => [$s['api']['subject']]] as $group => $subjects) {
        Tt::send($tenant, $admin, 'PUT', "/groups/{$group}/subjects", ['subjects' => $subjects])->assertOk();
    }
    // Tutor de A (no cuenta para `clase`), MAT en B, LEN en el subgrupo D1 de C y MAT en D (borrada).
    Tt::send($tenant, $admin, 'PUT', "/groups/{$groupA}/tutors", ['tutors' => [$user->public_id]])->assertOk();
    Tt::postAssignment($tenant, $admin, $user, $groupB, $s['api']['subject'])->assertCreated();
    Tt::postAssignment($tenant, $admin, $user, $groupC, $lengua, $d1)->assertCreated();
    $deleted = Tt::postAssignment($tenant, $admin, $user, $groupD, $s['api']['subject'])->assertCreated()->json('public_id');
    Tt::send($tenant, $admin, 'DELETE', "/teaching-assignments/{$deleted}")->assertNoContent();

    app(TenantContext::class)->runFor($tenant->id, function () use ($user, $s, $groupB, $groupC, $lengua): void {
        $gB = Group::query()->where('public_id', $groupB)->value('id');
        $gC = Group::query()->where('public_id', $groupC)->value('id');
        $mat = Subject::query()->where('public_id', $s['api']['subject'])->value('id');
        $len = Subject::query()->where('public_id', $lengua)->value('id');
        $membership = app(TeachingMembership::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $pairs = $membership->classPairsFor($user->id, $s['year']->id);
        $again = $membership->classPairsFor($user->id, $s['year']->id);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $expected = [['group_id' => (int) $gB, 'subject_id' => (int) $mat], ['group_id' => (int) $gC, 'subject_id' => (int) $len]];

        expect($pairs)->toBe($expected)
            ->and($queries)->toBe(1)
            ->and($again)->toBe($expected)
            ->and($membership->classPairsFor($user->id, $s['year']->id + 9999))->toBe([])
            ->and($membership->classPairsFor($user->id + 9999, $s['year']->id))->toBe([]);
    });
});

test('INV-001 CA-ACAD-114: classPairsFor no ve asignaciones de otro centro', function (): void {
    $a = Tt::scenario('cp-iso-a');
    Tt::postAssignment($a['tenant'], $a['admin'], $a['t1'], $a['api']['group'], $a['api']['subject'])->assertCreated();
    $b = Tt::scenario('cp-iso-b');

    $fromB = app(TenantContext::class)->runFor($b['tenant']->id, fn (): array => app(TeachingMembership::class)->classPairsFor($a['t1']->id, $a['year']->id));
    $fromA = app(TenantContext::class)->runFor($a['tenant']->id, fn (): array => app(TeachingMembership::class)->classPairsFor($a['t1']->id, $a['year']->id));

    expect($fromB)->toBe([])->and($fromA)->toHaveCount(1);
});

/**
 * Sesión del lunes 08:30-09:25 del profesor `t1` en el grupo del árbol, por modelo (sin validar conflictos).
 *
 * @return array{session: TimetableSession, assignment_id: int}
 */
function tsdMondaySession(array $s, ?string $subgroup = null): array
{
    $assignment = Tt::postAssignment($s['tenant'], $s['admin'], $s['t1'], $s['api']['group'], $s['api']['subject'], $subgroup)->assertCreated()->json('public_id');
    $row = Api::row($s['tenant'], 'teaching_assignments', $assignment);
    $model = app(TenantContext::class)->runFor($s['tenant']->id, fn () => \App\Modules\Acad\Domain\Models\TeachingAssignment::query()->findOrFail($row->id));

    return ['session' => Tt::session($s['tenant'], $s['year'], $s['slots'][0], $model), 'assignment_id' => (int) $row->id];
}

test('RN-ACAD-165 RN-ACAD-177: sessionsOfUserOn devuelve solo las sesiones del usuario que ocurren ese día de la semana, con grupo, asignatura y franja', function (): void {
    $s = Tt::scenario('tsd-user');
    ['session' => $session] = tsdMondaySession($s);

    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($s, $session): void {
        $directory = app(TimetableSessionDirectory::class);
        $monday = $directory->sessionsOfUserOn($s['t1']->id, $s['year']->id, CarbonImmutable::parse(TSD_MONDAY));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $directory->sessionsOfUserOn($s['t1']->id, $s['year']->id, CarbonImmutable::parse(TSD_MONDAY));
        $memoQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($monday)->toHaveCount(1)
            ->and($monday[0]->publicId)->toBe($session->public_id)
            ->and($monday[0]->groupId)->toBe((int) Group::query()->where('public_id', $s['api']['group'])->value('id'))
            ->and($monday[0]->subjectId)->toBe((int) Subject::query()->where('public_id', $s['api']['subject'])->value('id'))
            ->and($monday[0]->subgroupId)->toBeNull()
            ->and($monday[0]->weekday)->toBe(1)
            ->and($monday[0]->startsAt)->toStartWith('08:30')
            ->and($monday[0]->frameType)->toBe('ordinaria')
            ->and($monday[0]->occursOnDate)->toBeTrue()
            ->and($memoQueries)->toBe(0)
            // Otro día de la semana, otro usuario u otro curso: nada.
            ->and($directory->sessionsOfUserOn($s['t1']->id, $s['year']->id, CarbonImmutable::parse('2026-11-03')))->toBe([])
            ->and($directory->sessionsOfUserOn($s['t2']->id, $s['year']->id, CarbonImmutable::parse(TSD_MONDAY)))->toBe([])
            ->and($directory->sessionsOfUserOn($s['t1']->id, $s['year']->id + 9999, CarbonImmutable::parse(TSD_MONDAY)))->toBe([]);
    });
});

test('RN-ACAD-165: findByPublicIdOn responde si la sesión ocurre en la fecha y proyecta el subgrupo sobre su grupo; borrada o inexistente es null', function (): void {
    $s = Tt::scenario('tsd-find');
    $subgroup = Tt::send($s['tenant'], $s['admin'], 'POST', "/groups/{$s['api']['group']}/subgroups", ['code' => 'Z9', 'name' => 'Z9'])->assertCreated()->json('public_id');
    ['session' => $session] = tsdMondaySession($s, $subgroup);

    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($s, $session): void {
        $directory = app(TimetableSessionDirectory::class);
        $onMonday = $directory->findByPublicIdOn($session->public_id, CarbonImmutable::parse(TSD_MONDAY));
        $onTuesday = $directory->findByPublicIdOn($session->public_id, CarbonImmutable::parse('2026-11-03'));

        expect($onMonday?->occursOnDate)->toBeTrue()
            ->and($onMonday?->subgroupId)->not->toBeNull()
            ->and($onMonday?->groupId)->toBe((int) Group::query()->where('public_id', $s['api']['group'])->value('id'))
            ->and($onMonday?->userId)->toBe($s['t1']->id)
            ->and($onTuesday?->occursOnDate)->toBeFalse()
            ->and($directory->findByPublicIdOn('01ARZ3NDEKTSV4RRFFQ69G5FAV', CarbonImmutable::parse(TSD_MONDAY)))->toBeNull();

        app()->forgetScopedInstances();
        TimetableSession::query()->where('public_id', $session->public_id)->firstOrFail()->delete();

        expect(app(TimetableSessionDirectory::class)->findByPublicIdOn($session->public_id, CarbonImmutable::parse(TSD_MONDAY)))->toBeNull()
            ->and(app(TimetableSessionDirectory::class)->sessionsOfUserOn($s['t1']->id, $s['year']->id, CarbonImmutable::parse(TSD_MONDAY)))->toBe([]);
    });
});

test('RN-ACAD-165 RN-ACAD-141: con un marco especial vigente, el ordinario de su etapa no ocurre ese día y el especial sí; fuera de su vigencia, al revés', function (): void {
    $s = Tt::scenario('tsd-special');
    ['session' => $ordinary] = tsdMondaySession($s);
    // Especial de la misma etapa solo la semana del 2026-11-02 al 2026-11-08, con una franja el lunes.
    $special = Tt::postFrame($s['tenant'], $s['admin'], Tt::frameBody($s['api']['level'], [
        'frame_type' => 'especial',
        'name_translations' => ['es-ES' => 'Jornada intensiva'],
        'valid_from' => '2026-11-02',
        'valid_to' => '2026-11-08',
        'slots' => [['weekday' => 1, 'starts_at' => '08:30', 'ends_at' => '09:25']],
    ]))->assertCreated()->json();
    $assignment = app(TenantContext::class)->runFor($s['tenant']->id, fn () => \App\Modules\Acad\Domain\Models\TeachingAssignment::query()->where('user_id', $s['t1']->id)->firstOrFail());
    $specialSession = Tt::session($s['tenant'], $s['year'], $special['slots'][0]['public_id'], $assignment);

    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($s, $ordinary, $specialSession): void {
        $directory = app(TimetableSessionDirectory::class);
        $inWeek = CarbonImmutable::parse(TSD_MONDAY);
        $outside = CarbonImmutable::parse('2026-11-09');

        expect(array_column($directory->sessionsOfUserOn($s['t1']->id, $s['year']->id, $inWeek), 'publicId'))->toBe([$specialSession->public_id])
            ->and($directory->findByPublicIdOn($ordinary->public_id, $inWeek)?->occursOnDate)->toBeFalse()
            ->and($directory->findByPublicIdOn($specialSession->public_id, $inWeek)?->occursOnDate)->toBeTrue()
            ->and(array_column($directory->sessionsOfUserOn($s['t1']->id, $s['year']->id, $outside), 'publicId'))->toBe([$ordinary->public_id])
            ->and($directory->findByPublicIdOn($specialSession->public_id, $outside)?->occursOnDate)->toBeFalse();
    });
});

test('INV-001 RN-ACAD-165: TimetableSessionDirectory no ve sesiones de otro centro', function (): void {
    $a = Tt::scenario('tsd-iso-a');
    ['session' => $session] = tsdMondaySession($a);
    $b = Tt::scenario('tsd-iso-b');

    $fromB = app(TenantContext::class)->runFor($b['tenant']->id, fn (): array => [
        app(TimetableSessionDirectory::class)->findByPublicIdOn($session->public_id, CarbonImmutable::parse(TSD_MONDAY)),
        app(TimetableSessionDirectory::class)->sessionsOfUserOn($a['t1']->id, $a['year']->id, CarbonImmutable::parse(TSD_MONDAY)),
    ]);
    $fromA = app(TenantContext::class)->runFor($a['tenant']->id, fn () => app(TimetableSessionDirectory::class)->findByPublicIdOn($session->public_id, CarbonImmutable::parse(TSD_MONDAY)));

    expect($fromB)->toBe([null, []])->and($fromA?->publicId)->toBe($session->public_id);
});
