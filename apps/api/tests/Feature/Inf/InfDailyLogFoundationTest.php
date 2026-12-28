<?php

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Inf\Application\DailyLogReader;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\FamUnitTestHelpers as Fam;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-003 (1.18-b, tramo 1), funcional.md §13.3, datos.md §1.7, permisos.md §3.1: tablas, vetos, resolutores y método de
// `alum` del parte diario. CA-INF-032, CA-INF-039, RN-INF-24, RN-INF-31, INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con los grupos A (con tramo) y B, y un alumno matriculado en A. */
function infLogWorld(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    $s['bandA'] = Inf::band($s, $s['groupA']);
    $s['enrollment'] = Inf::enroll($s, $s['groupA'], 'Uno');

    return $s;
}

function infIn(array $s, Closure $fn): mixed
{
    return app(TenantContext::class)->runFor($s['tenant']->id, $fn);
}

/** Parte escrito por el modelo (los *endpoints* son del tramo 2). */
function infLog(array $s, string $enrollment, ?string $group = null, array $overrides = []): DailyLog
{
    return infIn($s, function () use ($enrollment, $group, $overrides): DailyLog {
        $row = DB::table('enrollments')->where('public_id', $enrollment)->first();
        $groupId = $group === null ? $row->group_id : DB::table('groups')->where('public_id', $group)->value('id');

        return DailyLog::create($overrides + [
            'academic_year_id' => $row->academic_year_id,
            'enrollment_id' => $row->id,
            'group_id' => $groupId,
            'student_person_id' => DB::table('students')->where('id', $row->student_id)->value('person_id'),
            'log_date' => '2026-10-05',
            'status' => DailyLog::STATUS_DRAFT,
        ]);
    });
}

function infEntry(array $s, DailyLog $log, array $attributes): DailyLogEntry
{
    return infIn($s, fn (): DailyLogEntry => DailyLogEntry::create($attributes + [
        'academic_year_id' => $log->academic_year_id, 'daily_log_id' => $log->id,
    ]));
}

/** `true` si el motor rechaza la escritura (punto de salvaguarda para no abortar la transacción del test). */
function infRejected(array $s, Closure $fn): bool
{
    try {
        infIn($s, fn () => DB::transaction($fn));
    } catch (QueryException) {
        return true;
    }

    return false;
}

/** @return list<string> */
function infVisible(array $s, User $user, string $model): array
{
    return infIn($s, fn (): array => app(ScopedQuery::class)
        ->constrain($model::query(), 'agenda_infantil', app(PermissionResolver::class)->decide($user, 'agenda_infantil.leer'), $user)
        ->orderBy('id')->pluck('public_id')->all());
}

test('CA-INF-032: una matrícula con partes no se anula (409 infant_daily_logs); con el parte eliminado, sí', function (): void {
    $s = infLogWorld('inf-log-annul');
    $log = infLog($s, $s['enrollment']);

    $response = Inf::send($s, 'DELETE', "/enrollments/{$s['enrollment']}")->assertStatus(409);
    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_daily_logs']);

    infIn($s, fn () => $log->delete());
    Inf::send($s, 'DELETE', "/enrollments/{$s['enrollment']}")->assertNoContent();
});

test('CA-INF-039 RN-INF-12: con partes vivos no se cambia ni se quita el tramo (409); con los partes eliminados, sí', function (): void {
    $s = infLogWorld('inf-log-band');
    $log = infLog($s, $s['enrollment']);

    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '2-3'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.age_band_in_use');
    Inf::send($s, 'DELETE', "/infant-groups/{$s['bandA']}")->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.age_band_in_use');
    // Repetir el mismo tramo no lo cambia.
    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '1-2'])->assertOk();

    infIn($s, fn () => $log->delete());
    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '2-3'])->assertOk();
    Inf::send($s, 'DELETE', "/infant-groups/{$s['bandA']}")->assertNoContent();
});

test('CA-INF-039: el veto de borrado de grupo por partes actúa por sí solo, sin tramo ni matrículas; eliminados, no veta', function (): void {
    $s = infLogWorld('inf-log-group');
    // El parte conserva el grupo de ese día (RN-INF-31): B no tiene tramo ni alumnos.
    $log = infLog($s, $s['enrollment'], $s['groupB']);

    $response = Inf::send($s, 'DELETE', "/groups/{$s['groupB']}")->assertStatus(409);
    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_daily_logs']);

    infIn($s, fn () => $log->delete());
    Inf::send($s, 'DELETE', "/groups/{$s['groupB']}")->assertNoContent();
});

test('REQ-INF-003 RN-INF-22: la base exige los campos de cada tipo, rechaza los de otro y los valores fuera de vocabulario', function (): void {
    $s = infLogWorld('inf-log-checks');
    $log = infLog($s, $s['enrollment']);
    $entry = fn (array $a): bool => infRejected($s, fn () => DailyLogEntry::create($a + ['academic_year_id' => $log->academic_year_id, 'daily_log_id' => $log->id]));

    expect($entry(['kind' => 'comida', 'meal_service' => 'comida', 'meal_amount' => 'todo']))->toBeFalse()
        ->and($entry(['kind' => 'descanso', 'sleep_minutes' => 90, 'sleep_quality' => 'bueno']))->toBeFalse()
        ->and($entry(['kind' => 'higiene', 'hygiene_kind' => 'panal', 'occurred_at' => '10:30']))->toBeFalse()
        ->and($entry(['kind' => 'hito', 'detail' => 'Texto ficticio']))->toBeFalse()
        ->and($entry(['kind' => 'reposicion', 'supply_item' => 'panales']))->toBeFalse()
        ->and($entry(['kind' => 'comida', 'meal_service' => 'comida']))->toBeTrue()
        ->and($entry(['kind' => 'comida', 'meal_service' => 'cena', 'meal_amount' => 'todo']))->toBeTrue()
        ->and($entry(['kind' => 'descanso', 'sleep_minutes' => 1441, 'sleep_quality' => 'bueno']))->toBeTrue()
        ->and($entry(['kind' => 'descanso', 'sleep_minutes' => 30]))->toBeTrue()
        ->and($entry(['kind' => 'higiene', 'hygiene_kind' => 'panal', 'supply_item' => 'otro']))->toBeTrue()
        ->and($entry(['kind' => 'hito']))->toBeTrue()
        ->and($entry(['kind' => 'reposicion', 'supply_item' => 'panales', 'meal_amount' => 'todo']))->toBeTrue()
        ->and($entry(['kind' => 'hito', 'detail' => str_repeat('a', 501)]))->toBeTrue();
});

test('RN-INF-20 RN-INF-27: un parte vivo por matrícula y fecha, y client_ref único también frente a anotaciones borradas', function (): void {
    $s = infLogWorld('inf-log-unique');
    $log = infLog($s, $s['enrollment']);
    $copy = ['academic_year_id' => $log->academic_year_id, 'enrollment_id' => $log->enrollment_id, 'group_id' => $log->group_id, 'student_person_id' => $log->student_person_id, 'log_date' => '2026-10-05', 'status' => 'borrador'];

    expect(infRejected($s, fn () => DailyLog::create($copy)))->toBeTrue()
        ->and(infRejected($s, fn () => DailyLog::create(['status' => 'publicado', 'log_date' => '2026-10-06'] + $copy)))->toBeTrue();

    $entry = infEntry($s, $log, ['kind' => 'hito', 'detail' => 'Texto ficticio', 'client_ref' => 'REF-1']);
    infIn($s, fn () => $entry->delete());

    expect(infRejected($s, fn () => DailyLogEntry::create(['academic_year_id' => $log->academic_year_id, 'daily_log_id' => $log->id, 'kind' => 'hito', 'detail' => 'Otro', 'client_ref' => 'REF-1'])))->toBeTrue();

    infIn($s, fn () => $log->delete());
    expect(infRejected($s, fn () => DailyLog::create($copy)))->toBeFalse();
});

test('INV-003 ADR-035: la auditoría del parte registra fecha, estado y tipo, nunca el ánimo, los textos ni la persona', function (): void {
    $s = infLogWorld('inf-log-audit');
    $log = infLog($s, $s['enrollment'], null, ['mood' => 'contento', 'day_notes' => 'Observacion ficticia']);
    infEntry($s, $log, ['kind' => 'comida', 'meal_service' => 'comida', 'meal_amount' => 'mitad', 'detail' => 'Detalle ficticio']);

    foreach (['infant_daily_log', 'infant_daily_log_entry'] as $type) {
        $rows = Alum::audit($s['tenant'], $type, 'created');
        $json = json_encode($rows, JSON_THROW_ON_ERROR);

        expect($rows)->toHaveCount(1)
            ->and($json)->not->toContain('contento')
            ->and($json)->not->toContain('mitad')
            ->and($json)->not->toContain('ficticio')
            ->and($json)->not->toContain('ficticia');
    }
});

test('INV-001: un centro no ve ni puede referenciar los partes ni las matrículas de otro', function (): void {
    $a = infLogWorld('inf-log-iso-a');
    $log = infLog($a, $a['enrollment']);
    $b = infLogWorld('inf-log-iso-b');

    expect(infIn($b, fn (): int => DB::table('infant_daily_logs')->count()))->toBe(0)
        ->and(infIn($b, fn (): int => app(DailyLogReader::class)->liveCountOfGroup($log->group_id)))->toBe(0)
        ->and(infIn($a, fn (): int => app(DailyLogReader::class)->liveCountOfGroup($log->group_id)))->toBe(1)
        ->and(infRejected($b, fn () => DailyLog::create($log->only(['academic_year_id', 'enrollment_id', 'group_id', 'student_person_id']) + ['log_date' => '2026-10-07', 'status' => 'borrador'])))->toBeTrue()
        ->and(infIn($b, fn (): array => app(EnrollmentRoster::class)->dayEntriesByPublicIds([$a['enrollment']], CarbonImmutable::parse('2026-10-05'))))->toBe([]);
});

test('REQ-INF-003 §13.3.2 punto 1: dayEntriesByPublicIds da curso, grupo actual, si ocupa plaza, persona y ficha', function (): void {
    $s = infLogWorld('inf-log-roster');
    $future = Inf::enroll($s, $s['groupA'], 'Dos', '2026-12-01');
    $day = fn (string $date): array => infIn($s, fn (): array => app(EnrollmentRoster::class)->dayEntriesByPublicIds([$s['enrollment'], $future, '01ARZ3NDEKTSV4RRFFQ69G5FAV'], CarbonImmutable::parse($date)));
    $row = infIn($s, fn () => DB::table('enrollments')->where('public_id', $s['enrollment'])->first());
    $student = infIn($s, fn () => DB::table('students')->where('id', $row->student_id)->first());

    $entries = $day('2026-10-05');

    expect(array_keys($entries))->toEqualCanonicalizing([$s['enrollment'], $future])
        ->and((array) $entries[$s['enrollment']])->toBe([
            'enrollmentId' => (int) $row->id, 'publicId' => $s['enrollment'], 'academicYearId' => (int) $row->academic_year_id,
            'groupId' => (int) $row->group_id, 'occupiesPlace' => true, 'studentPersonId' => (int) $student->person_id, 'studentPublicId' => $student->public_id,
        ])
        ->and($entries[$future]->occupiesPlace)->toBeFalse()
        ->and($day('2026-09-09')[$s['enrollment']]->occupiesPlace)->toBeFalse();

    // Baja fechada a futuro: ocupa hasta el día anterior.
    Inf::send($s, 'POST', "/enrollments/{$s['enrollment']}/withdrawal", ['withdrawn_on' => '2027-02-01', 'withdrawal_reason' => 'traslado'])->assertOk();

    expect($day('2027-01-31')[$s['enrollment']]->occupiesPlace)->toBeTrue()
        ->and($day('2027-02-01')[$s['enrollment']]->occupiesPlace)->toBeFalse();
});

test('CA-INF-021 RN-INF-31 INV-002: el ámbito grupo alcanza los partes y anotaciones del grupo del día, y sin asignación, nada', function (): void {
    $s = infLogWorld('inf-log-scope-group');
    $mine = infLog($s, $s['enrollment']);
    $other = infLog($s, Inf::enroll($s, $s['groupB'], 'Dos'));
    $myEntry = infEntry($s, $mine, ['kind' => 'hito', 'detail' => 'Texto ficticio']);
    infEntry($s, $other, ['kind' => 'hito', 'detail' => 'Texto ficticio']);
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'educadora', ['agenda_infantil.leer' => 'grupo']);
    $idle = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'sin_grupo', ['agenda_infantil.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupA']}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();

    expect(infVisible($s, $teacher, DailyLog::class))->toBe([$mine->public_id])
        ->and(infVisible($s, $teacher, DailyLogEntry::class))->toBe([$myEntry->public_id])
        ->and(infVisible($s, $idle, DailyLog::class))->toBe([])
        ->and(infVisible($s, $idle, DailyLogEntry::class))->toBe([]);
});

test('CA-INF-022 CA-INF-023 CA-INF-037 RN-INF-24: unidad_familiar solo alcanza lo publicado de su hijo, y nada si el vínculo restringe salud', function (): void {
    $s = infLogWorld('inf-log-scope-family');
    $sibling = Inf::enroll($s, $s['groupA'], 'Dos');
    $published = ['status' => 'publicado', 'published_at' => '2026-10-05 16:00:00+00'];
    $mine = infLog($s, $s['enrollment'], null, $published);
    $draft = infLog($s, $s['enrollment'], null, ['log_date' => '2026-10-06']);
    $foreign = infLog($s, $sibling, null, $published);
    $myEntry = infEntry($s, $mine, ['kind' => 'hito', 'detail' => 'Texto ficticio']);
    infEntry($s, $draft, ['kind' => 'hito', 'detail' => 'Texto ficticio']);
    infEntry($s, $foreign, ['kind' => 'hito', 'detail' => 'Texto ficticio']);

    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $personPublicId = infIn($s, fn (): string => DB::table('people')->where('id', $mine->student_person_id)->value('public_id'));
    $person = Alum::person($s['tenant'], $personPublicId);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor', ['agenda_infantil.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');

    expect(infVisible($s, $tutor, DailyLog::class))->toBe([$mine->public_id])
        ->and(infVisible($s, $tutor, DailyLogEntry::class))->toBe([$myEntry->public_id]);

    Fam::call($s['tenant'], $s['admin'], 'patch', "/guardian-links/{$link}", ['restricted_categories' => ['salud']])->assertOk();

    expect(infVisible($s, $tutor, DailyLog::class))->toBe([])
        ->and(infVisible($s, $tutor, DailyLogEntry::class))->toBe([]);
});

test('REQ-INF-003 (#1123): las FK del parte a usuarios y a matrícula tienen índice del lado hijo', function (): void {
    $indexes = collect(DB::connection('pgsql_owner')->select("SELECT indexname, indexdef FROM pg_indexes WHERE tablename = 'infant_daily_logs'"))
        ->pluck('indexdef', 'indexname');

    expect($indexes['infant_daily_logs_tenant_published_by_idx'] ?? '')->toContain('(tenant_id, published_by)')
        ->and($indexes['infant_daily_logs_tenant_year_enrollment_idx'] ?? '')->toContain('(tenant_id, academic_year_id, enrollment_id)');
});
