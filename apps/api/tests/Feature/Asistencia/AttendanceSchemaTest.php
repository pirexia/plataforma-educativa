<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Modules\Curso\Domain\Models\AcademicYear;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2 T1), asistencia.md §5.1, §5.2, §5.5, §5.6, CA-ACAD-160 (disparador de curso, sin acciones
// referenciales, escritura en curso cerrado), RN-ACAD-160, RN-ACAD-161, RN-ACAD-163, RN-ACAD-167, RN-ACAD-168, INV-001, INV-003,
// INV-004, INV-005, INV-015, ADR-029, ADR-035, ADR-057, AR-13, AR-16: esquema real de `attendance_rolls` y `attendance_marks`
// con base de datos real (ADR-033 §10).

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** SQLSTATE del error que lanza la escritura (en su propia transacción), o `null` si se acepta. */
function attendanceSqlState(Closure $write): ?string
{
    try {
        DB::transaction($write);
    } catch (QueryException $e) {
        return $e->errorInfo[0] ?? null;
    }

    return null;
}

test('asistencia.md §5.1 §5.2 ADR-029: las tablas tienen las columnas y tipos de la especificación, RLS forzada, public_id ULID, autoría y borrado lógico', function (): void {
    $owner = DB::connection('pgsql_owner');
    $rolls = $owner->table('information_schema.columns')->where('table_name', 'attendance_rolls')->get()->keyBy('column_name');
    $marks = $owner->table('information_schema.columns')->where('table_name', 'attendance_marks')->get()->keyBy('column_name');

    expect($rolls->keys()->all())->toEqualCanonicalizing([
        'id', 'tenant_id', 'public_id', 'academic_year_id', 'group_id', 'roll_date', 'timetable_session_id', 'subject_id', 'version',
        'taken_by', 'recorded_at', 'roster_enrollment_ids', 'roster_size', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by',
    ])
        ->and($rolls['public_id']->data_type)->toBe('character')
        ->and((int) $rolls['public_id']->character_maximum_length)->toBe(26)
        ->and($rolls['roll_date']->data_type)->toBe('date')
        ->and($rolls['timetable_session_id']->is_nullable)->toBe('YES')
        ->and($rolls['subject_id']->is_nullable)->toBe('YES')
        ->and($rolls['version']->column_default)->toBe('1')
        ->and($rolls['recorded_at']->data_type)->toBe('timestamp with time zone')
        ->and($rolls['recorded_at']->is_nullable)->toBe('YES')
        ->and($rolls['roster_enrollment_ids']->data_type)->toBe('ARRAY')
        ->and($rolls['roster_enrollment_ids']->udt_name)->toBe('_int8')
        ->and($rolls['roster_enrollment_ids']->is_nullable)->toBe('NO')
        ->and($rolls['taken_by']->is_nullable)->toBe('NO')
        ->and($rolls['deleted_at']->data_type)->toBe('timestamp with time zone');

    expect($marks->keys()->all())->toEqualCanonicalizing([
        'id', 'tenant_id', 'public_id', 'academic_year_id', 'roll_id', 'enrollment_id', 'mark_type', 'justified_at', 'justified_by',
        'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by',
    ])
        ->and($marks['mark_type']->data_type)->toBe('text')
        ->and($marks['justified_at']->data_type)->toBe('timestamp with time zone')
        ->and($marks['justified_at']->is_nullable)->toBe('YES')
        ->and($marks['justified_by']->is_nullable)->toBe('YES');

    foreach (['attendance_rolls', 'attendance_marks'] as $table) {
        $rls = $owner->selectOne("SELECT relrowsecurity AS on, relforcerowsecurity AS forced FROM pg_class WHERE oid = '{$table}'::regclass");

        expect($rls->on)->toBeTrue($table)->and($rls->forced)->toBeTrue($table);
    }
});

test('CA-ACAD-160 RN-ACAD-160 ADR-057 AR-13: ambas tablas llevan el disparador academic_year_write_guard y ninguna FK usa acciones referenciales', function (): void {
    foreach (['attendance_rolls', 'attendance_marks'] as $table) {
        $trigger = DB::connection('pgsql_owner')->selectOne(<<<SQL
            SELECT count(*) AS n FROM pg_trigger t
            JOIN pg_proc p ON p.oid = t.tgfoid AND p.proname = 'assert_academic_year_writable'
            WHERE t.tgrelid = '{$table}'::regclass AND t.tgname = 'academic_year_write_guard' AND t.tgenabled <> 'D' AND NOT t.tgisinternal
            SQL);
        $referential = DB::connection('pgsql_owner')->select(
            "SELECT conname FROM pg_constraint WHERE conrelid = '{$table}'::regclass AND contype = 'f' AND (confdeltype <> 'a' OR confupdtype <> 'a')"
        );

        expect((int) $trigger->n)->toBe(1, $table)->and($referential)->toBe([], $table);
    }
});

test('asistencia.md §5.1 §5.2 AR-16: las FK compuestas con el curso existen, son MATCH SIMPLE y el único de destino de las marcas existe; cada FK tiene índice por prefijo', function (): void {
    $owner = DB::connection('pgsql_owner');
    $foreign = $owner->table('pg_constraint')->whereRaw("conrelid IN ('attendance_rolls'::regclass, 'attendance_marks'::regclass)")->where('contype', 'f')->pluck('confmatchtype', 'conname');
    $unique = $owner->selectOne("SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conrelid = 'attendance_rolls'::regclass AND conname = 'attendance_rolls_tenant_year_id_unique'");

    expect($foreign->all())->each->toBe('s')
        ->and($foreign->keys()->all())->toContain(
            'attendance_rolls_tenant_year_group_foreign', 'attendance_rolls_tenant_session_foreign', 'attendance_rolls_tenant_subject_foreign',
            'attendance_marks_tenant_year_roll_foreign', 'attendance_marks_tenant_year_enrollment_foreign', 'attendance_marks_justified_by_fkey',
        )
        ->and($unique->def)->toBe('UNIQUE (tenant_id, academic_year_id, id)');

    foreach (['attendance_rolls', 'attendance_marks'] as $table) {
        $uncovered = $owner->select(<<<SQL
            SELECT c.conname FROM pg_constraint c
            WHERE c.contype = 'f' AND c.conrelid = '{$table}'::regclass
              AND c.conname NOT LIKE '%\_created\_by\_foreign' AND c.conname NOT LIKE '%\_updated\_by\_foreign'
              AND NOT EXISTS (
                  SELECT 1 FROM pg_index i
                  WHERE i.indrelid = c.conrelid AND i.indpred IS NULL
                    AND (i.indkey::int2[])[0:cardinality(c.conkey) - 1] = c.conkey
              )
            SQL);

        expect($uncovered)->toBe([], $table);
    }
});

test('asistencia.md §5.1 §5.2 §5.5: existen los únicos parciales de la clave del pase y de la marca y los índices de la especificación', function (): void {
    $indexes = DB::connection('pgsql_owner')->table('pg_indexes')->whereIn('tablename', ['attendance_rolls', 'attendance_marks'])->pluck('indexdef', 'indexname');

    expect($indexes['attendance_rolls_tenant_session_date_unique'])->toContain('UNIQUE', '(tenant_id, timetable_session_id, roll_date)', 'timetable_session_id IS NOT NULL', 'deleted_at IS NULL')
        ->and($indexes['attendance_rolls_tenant_group_date_daily_unique'])->toContain('UNIQUE', '(tenant_id, group_id, roll_date)', 'timetable_session_id IS NULL', 'deleted_at IS NULL')
        ->and($indexes['attendance_rolls_tenant_year_group_date_idx'])->toContain('(tenant_id, academic_year_id, group_id, roll_date)')
        ->and($indexes['attendance_rolls_tenant_group_subject_idx'])->toContain('(tenant_id, group_id, subject_id)', 'subject_id IS NOT NULL')
        ->and($indexes['attendance_marks_tenant_roll_enrollment_unique'])->toContain('UNIQUE', '(tenant_id, roll_id, enrollment_id)', 'deleted_at IS NULL')
        ->and($indexes['attendance_marks_tenant_year_enrollment_alive_idx'])->toContain('(tenant_id, academic_year_id, enrollment_id)', 'deleted_at IS NULL');
});

test('RN-ACAD-163 RN-ACAD-168 §5.1 §5.2: el motor impide dos pases vivos con la misma clave, una marca viva repetida y deja libre la clave tras anular', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $daily = AttendanceRoll::factory()->create();
        $dupe = ['academic_year_id' => $daily->academic_year_id, 'group_id' => $daily->group_id, 'roll_date' => '2027-10-04', 'roster_enrollment_ids' => $daily->roster_enrollment_ids, 'roster_size' => 1, 'taken_by' => $daily->taken_by];

        // Pase diario repetido (mismo grupo y fecha, sin sesión).
        expect(attendanceSqlState(fn () => AttendanceRoll::create($dupe)))->toBe('23505');

        // Otra fecha del mismo grupo y un grupo-fecha distinto, sí.
        expect(attendanceSqlState(fn () => AttendanceRoll::create([...$dupe, 'roll_date' => '2027-10-05'])))->toBeNull();

        // Una marca viva por (pase, matrícula).
        $enrollment = $daily->roster_enrollment_ids[0];
        $mark = AttendanceMark::create(['academic_year_id' => $daily->academic_year_id, 'roll_id' => $daily->id, 'enrollment_id' => $enrollment, 'mark_type' => 'falta']);
        $second = ['academic_year_id' => $daily->academic_year_id, 'roll_id' => $daily->id, 'enrollment_id' => $enrollment, 'mark_type' => 'retraso'];

        expect(attendanceSqlState(fn () => AttendanceMark::create($second)))->toBe('23505');

        // Tras la baja lógica de la marca, la clave queda libre; tras anular el pase, también la de este.
        $mark->delete();
        expect(attendanceSqlState(fn () => AttendanceMark::create($second)))->toBeNull();

        $daily->delete();
        expect(attendanceSqlState(fn () => AttendanceRoll::create($dupe)))->toBeNull();
    });
});

test('RN-ACAD-167 §5.1 §5.2: los CHECK del motor rechazan sesión sin asignatura, versión 0, lista incoherente, tipo de marca ajeno y justificación a medias', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $base = AttendanceRoll::factory()->create();
        $keep = ['academic_year_id' => $base->academic_year_id, 'group_id' => $base->group_id, 'taken_by' => $base->taken_by, 'roster_enrollment_ids' => $base->roster_enrollment_ids, 'roster_size' => 1];
        $actor = User::factory()->create();

        // 23514 = check_violation.
        expect(attendanceSqlState(fn () => AttendanceRoll::create([...$keep, 'roll_date' => '2027-10-06', 'subject_id' => 1])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceRoll::create([...$keep, 'roll_date' => '2027-10-06', 'version' => 0])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceRoll::create([...$keep, 'roll_date' => '2027-10-06', 'roster_size' => 2])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceRoll::create([...$keep, 'roll_date' => '2027-10-06', 'roster_enrollment_ids' => []])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceRoll::create([...$keep, 'roll_date' => '2027-10-06', 'roster_enrollment_ids' => [], 'roster_size' => 0, 'version' => 1])))->toBeNull();

        $mark = ['academic_year_id' => $base->academic_year_id, 'roll_id' => $base->id, 'enrollment_id' => $base->roster_enrollment_ids[0]];

        expect(attendanceSqlState(fn () => AttendanceMark::create([...$mark, 'mark_type' => 'ausente'])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceMark::create([...$mark, 'mark_type' => 'falta', 'justified_at' => now()])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceMark::create([...$mark, 'mark_type' => 'falta', 'justified_by' => $actor->id])))->toBe('23514')
            ->and(attendanceSqlState(fn () => AttendanceMark::create([...$mark, 'mark_type' => 'falta', 'justified_at' => now(), 'justified_by' => $actor->id])))->toBeNull();
    });
});

test('RN-ACAD-160 RN-ACAD-161 §5.1: la FK compuesta impide un pase cuyo curso difiera del de su grupo y una marca cuyo curso difiera del de su pase', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $roll = AttendanceRoll::factory()->create();
        // Otro curso académico del centro (el factory reutiliza el de `planificacion`; este es el `activo`).
        $activeYear = AcademicYear::create(['code' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => AcademicYearStatus::Activo]);
        $otherYear = Enrollment::factory()->inGroup()->create(['academic_year_id' => $activeYear->id]);

        // 23503 = foreign_key_violation: el grupo es de otro curso.
        $divergent = ['academic_year_id' => $roll->academic_year_id, 'group_id' => $otherYear->group_id, 'roll_date' => '2027-10-07', 'taken_by' => $roll->taken_by, 'roster_enrollment_ids' => [], 'roster_size' => 0];

        expect(attendanceSqlState(fn () => AttendanceRoll::create($divergent)))->toBe('23503');

        // Marca con el curso de otra matrícula.
        expect(attendanceSqlState(fn () => AttendanceMark::create([
            'academic_year_id' => $otherYear->academic_year_id, 'roll_id' => $roll->id, 'enrollment_id' => $otherYear->id, 'mark_type' => 'falta',
        ])))->toBe('23503');
    });
});

test('INV-001 CA-ACAD-175 ADR-033 §5: la RLS oculta pases y marcas de otro centro y rechaza escribir con tenant_id ajeno', function (): void {
    $other = Tenant::factory()->create();
    $mine = app(TenantContext::class)->runFor($this->tenant->id, fn () => AttendanceMark::factory()->create());
    $theirs = app(TenantContext::class)->runFor($other->id, fn () => AttendanceMark::factory()->create());

    app(TenantContext::class)->runFor($this->tenant->id, function () use ($mine, $theirs, $other): void {
        expect(AttendanceRoll::query()->count())->toBe(1)
            ->and(AttendanceMark::query()->pluck('id')->all())->toBe([$mine->id])
            ->and(AttendanceMark::query()->where('public_id', $theirs->public_id)->first())->toBeNull()
            ->and(AttendanceRoll::withTrashed()->where('public_id', AttendanceRoll::withoutGlobalScopes()->where('id', $theirs->roll_id)->value('public_id') ?? 'x')->first())->toBeNull()
            ->and(DB::table('attendance_rolls')->where('tenant_id', $other->id)->count())->toBe(0)
            ->and(DB::table('attendance_marks')->where('tenant_id', $other->id)->count())->toBe(0);

        // WITH CHECK: 42501 = insufficient_privilege (política de seguridad a nivel de fila).
        expect(attendanceSqlState(fn () => DB::table('attendance_rolls')->insert(['tenant_id' => $other->id, 'public_id' => (string) Str::ulid()])))->toBe('42501');
    });
});

test('CA-ACAD-160 RN-ACAD-160 ADR-057: con el curso cerrado, crear, corregir o anular un pase o una marca falla en el motor y nada cambia', function (): void {
    $s = Att::world('asist-closed');
    $roll = Att::roll($s, 'groupA', 'sessionP', '2026-11-02', [$s['enrollments'][0], $s['enrollments'][1]]);
    $mark = Att::mark($s, $roll, $s['enrollments'][0]);

    En::closeYear($s, $s['year']);

    Att::as($s, function () use ($s, $roll, $mark): void {
        // YC001: curso de solo lectura (`AcademicYearClosedTranslator` lo convierte en 409 en los endpoints de T2).
        expect(attendanceSqlState(fn () => AttendanceRoll::create(['academic_year_id' => $s['year']->id, 'group_id' => $s['ids']['groupA'], 'roll_date' => '2026-11-03', 'taken_by' => $s['admin']->id, 'roster_enrollment_ids' => [], 'roster_size' => 0])))->toBe('YC001')
            ->and(attendanceSqlState(fn () => AttendanceMark::create(['academic_year_id' => $s['year']->id, 'roll_id' => $roll->id, 'enrollment_id' => $s['enrollments'][1], 'mark_type' => 'retraso'])))->toBe('YC001')
            ->and(attendanceSqlState(fn () => $roll->forceFill(['version' => 2])->save()))->toBe('YC001')
            ->and(attendanceSqlState(fn () => $mark->forceFill(['mark_type' => 'retraso'])->save()))->toBe('YC001')
            ->and(attendanceSqlState(fn () => $mark->delete()))->toBe('YC001')
            ->and(attendanceSqlState(fn () => $roll->delete()))->toBe('YC001');

        expect(AttendanceRoll::query()->count())->toBe(1)
            ->and(AttendanceRoll::query()->value('version'))->toBe(1)
            ->and(AttendanceMark::query()->value('mark_type'))->toBe('falta');
    });
});

test('INV-003 INV-004 INV-005 ADR-035 ADR-034 §3 §5.6: crear, corregir y anular un pase y una marca se audita con sus alias, la lista guardada consta en el created y el borrado es lógico', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $roll = AttendanceRoll::factory()->create();
        $mark = AttendanceMark::create(['academic_year_id' => $roll->academic_year_id, 'roll_id' => $roll->id, 'enrollment_id' => $roll->roster_enrollment_ids[0], 'mark_type' => 'falta']);

        $roll->forceFill(['version' => 2])->save();
        $mark->delete();
        $roll->delete();

        $rollEvents = AuditLog::query()->where('auditable_type', 'attendance_roll')->where('auditable_id', $roll->id)->orderBy('id')->get();
        $markEvents = AuditLog::query()->where('auditable_type', 'attendance_mark')->where('auditable_id', $mark->id)->orderBy('id')->get();

        expect($rollEvents->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
            ->and($markEvents->pluck('event')->all())->toBe(['created', 'deleted'])
            // `RN-ACAD-167`: la lista guardada queda en el `created` del pase (ids, nunca nombres).
            ->and(json_encode($rollEvents[0]->changes))->toContain('roster_enrollment_ids', 'roster_size');

        // Borrado lógico: las filas siguen en la tabla con `deleted_at` y con los campos de autoría.
        $row = DB::table('attendance_rolls')->where('id', $roll->id)->first();

        expect($row->deleted_at)->not->toBeNull()
            ->and(array_key_exists('created_by', (array) $row))->toBeTrue()
            ->and(array_key_exists('updated_by', (array) $row))->toBeTrue()
            ->and(DB::table('attendance_marks')->where('id', $mark->id)->value('deleted_at'))->not->toBeNull();
    });
});
