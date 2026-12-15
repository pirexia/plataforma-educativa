<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Modules\Curso\Domain\Models\AcademicYear;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-b T1), asistencia.md §5.3, §5.5, §5.6, RN-ACAD-160 (disparador de curso en las alertas, no en los ajustes),
// RN-ACAD-190 (una alerta por matrícula y recuento), RN-ACAD-192, CA-ACAD-160, CA-ACAD-187 (una sola fila de ajustes; rango del
// umbral), INV-001, INV-003, INV-004, INV-005, INV-015, ADR-029, ADR-035, ADR-057, AR-13, AR-16: esquema real de
// `attendance_settings` y `attendance_alerts` con base de datos real (ADR-033 §10).

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** SQLSTATE del error que lanza la escritura (en su propia transacción), o `null` si se acepta. */
function settingsSqlState(Closure $write): ?string
{
    try {
        DB::transaction($write);
    } catch (QueryException $e) {
        return $e->errorInfo[0] ?? null;
    }

    return null;
}

test('asistencia.md §5.3 ADR-029: las tablas tienen las columnas y tipos de la especificación, RLS forzada, public_id ULID, autoría y borrado lógico; los ajustes no llevan academic_year_id', function (): void {
    $owner = DB::connection('pgsql_owner');
    $settings = $owner->table('information_schema.columns')->where('table_name', 'attendance_settings')->get()->keyBy('column_name');
    $alerts = $owner->table('information_schema.columns')->where('table_name', 'attendance_alerts')->get()->keyBy('column_name');

    expect($settings->keys()->all())->toEqualCanonicalizing([
        'id', 'tenant_id', 'public_id', 'unjustified_absence_threshold', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by',
    ])
        ->and($settings['public_id']->data_type)->toBe('character')
        ->and((int) $settings['public_id']->character_maximum_length)->toBe(26)
        ->and($settings['unjustified_absence_threshold']->data_type)->toBe('integer')
        ->and($settings['unjustified_absence_threshold']->is_nullable)->toBe('YES');

    expect($alerts->keys()->all())->toEqualCanonicalizing([
        'id', 'tenant_id', 'public_id', 'academic_year_id', 'enrollment_id', 'group_id', 'absence_count', 'threshold', 'status',
        'attended_by', 'attended_at', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by',
    ])
        ->and($alerts['status']->data_type)->toBe('text')
        ->and($alerts['status']->column_default)->toContain('abierta')
        ->and($alerts['attended_by']->is_nullable)->toBe('YES')
        ->and($alerts['attended_at']->data_type)->toBe('timestamp with time zone')
        ->and($alerts['attended_at']->is_nullable)->toBe('YES')
        ->and($alerts['deleted_at']->data_type)->toBe('timestamp with time zone');

    foreach (['attendance_settings', 'attendance_alerts'] as $table) {
        $rls = $owner->selectOne("SELECT relrowsecurity AS on, relforcerowsecurity AS forced FROM pg_class WHERE oid = '{$table}'::regclass");

        expect($rls->on)->toBeTrue($table)->and($rls->forced)->toBeTrue($table);
    }
});

test('CA-ACAD-160 RN-ACAD-160 ADR-057 AR-13: las alertas llevan el disparador academic_year_write_guard y los ajustes, no; ninguna FK usa acciones referenciales', function (): void {
    $guard = fn (string $table): int => (int) DB::connection('pgsql_owner')->selectOne(<<<SQL
        SELECT count(*) AS n FROM pg_trigger t
        JOIN pg_proc p ON p.oid = t.tgfoid AND p.proname = 'assert_academic_year_writable'
        WHERE t.tgrelid = '{$table}'::regclass AND t.tgname = 'academic_year_write_guard' AND t.tgenabled <> 'D' AND NOT t.tgisinternal
        SQL)->n;

    expect($guard('attendance_alerts'))->toBe(1)->and($guard('attendance_settings'))->toBe(0);

    foreach (['attendance_settings', 'attendance_alerts'] as $table) {
        $referential = DB::connection('pgsql_owner')->select(
            "SELECT conname FROM pg_constraint WHERE conrelid = '{$table}'::regclass AND contype = 'f' AND (confdeltype <> 'a' OR confupdtype <> 'a')"
        );

        expect($referential)->toBe([], $table);
    }
});

test('asistencia.md §5.3 AR-16: las FK de las alertas son compuestas con el centro y el curso, MATCH SIMPLE, y cada FK tiene un índice no parcial por prefijo', function (): void {
    $owner = DB::connection('pgsql_owner');
    $foreign = $owner->table('pg_constraint')->whereRaw("conrelid = 'attendance_alerts'::regclass")->where('contype', 'f')->pluck('confmatchtype', 'conname');

    expect($foreign->all())->each->toBe('s')
        ->and($foreign->keys()->all())->toContain(
            'attendance_alerts_tenant_year_enrollment_foreign', 'attendance_alerts_tenant_year_group_foreign', 'attendance_alerts_attended_by_fkey',
        );

    foreach (['attendance_alerts_tenant_year_enrollment_foreign' => '(tenant_id, academic_year_id, enrollment_id)', 'attendance_alerts_tenant_year_group_foreign' => '(tenant_id, academic_year_id, group_id)', 'attendance_alerts_attended_by_fkey' => '(tenant_id, attended_by)'] as $name => $columns) {
        expect($owner->selectOne("SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = '{$name}'")->def)->toContain("FOREIGN KEY {$columns}");
    }

    foreach (['attendance_settings', 'attendance_alerts'] as $table) {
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

test('asistencia.md §5.3 §5.5: existen el único parcial de ajustes, el único parcial de (matrícula, recuento) y el índice de la bandeja de alertas', function (): void {
    $indexes = DB::connection('pgsql_owner')->table('pg_indexes')->whereIn('tablename', ['attendance_settings', 'attendance_alerts'])->pluck('indexdef', 'indexname');

    expect($indexes['attendance_settings_tenant_unique'])->toContain('UNIQUE', '(tenant_id)', 'deleted_at IS NULL')
        ->and($indexes['attendance_alerts_tenant_enrollment_count_unique'])->toContain('UNIQUE', '(tenant_id, enrollment_id, absence_count)', 'deleted_at IS NULL')
        ->and($indexes['attendance_alerts_tenant_year_status_created_idx'])->toContain('(tenant_id, academic_year_id, status, created_at DESC, id DESC)');
});

test('CA-ACAD-187 RN-ACAD-190: el motor impide dos filas de ajustes vivas por centro y deja libre la clave tras la baja lógica; el umbral admite solo 1 a 999 o nulo', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $first = AttendanceSetting::create(['unjustified_absence_threshold' => 5]);

        // 23505 = unique_violation; 23514 = check_violation.
        expect(settingsSqlState(fn () => AttendanceSetting::create(['unjustified_absence_threshold' => 3])))->toBe('23505')
            ->and(settingsSqlState(fn () => $first->forceFill(['unjustified_absence_threshold' => 0])->save()))->toBe('23514')
            ->and(settingsSqlState(fn () => $first->forceFill(['unjustified_absence_threshold' => 1000])->save()))->toBe('23514')
            ->and(settingsSqlState(fn () => $first->forceFill(['unjustified_absence_threshold' => 999])->save()))->toBeNull()
            ->and(settingsSqlState(fn () => $first->forceFill(['unjustified_absence_threshold' => 1])->save()))->toBeNull()
            ->and(settingsSqlState(fn () => $first->forceFill(['unjustified_absence_threshold' => null])->save()))->toBeNull();

        $first->delete();

        expect(settingsSqlState(fn () => AttendanceSetting::create(['unjustified_absence_threshold' => 3])))->toBeNull();
    });
});

test('RN-ACAD-190 RN-ACAD-192 §5.3: el motor impide dos alertas vivas con el mismo recuento y matrícula, y rechaza recuento 0, estado ajeno y atención a medias', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $alert = AttendanceAlert::factory()->create();
        $base = ['academic_year_id' => $alert->academic_year_id, 'enrollment_id' => $alert->enrollment_id, 'group_id' => $alert->group_id, 'threshold' => 3];
        $actor = User::factory()->create();

        expect(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 3])))->toBe('23505')
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 6])))->toBeNull()
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 0])))->toBe('23514')
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 9, 'threshold' => 1000])))->toBe('23514')
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 9, 'status' => 'cerrada'])))->toBe('23514')
            // `atendida` exige quién y cuándo; `abierta`, ninguno de los dos.
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 9, 'status' => 'atendida'])))->toBe('23514')
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 9, 'status' => 'abierta', 'attended_by' => $actor->id, 'attended_at' => now()])))->toBe('23514')
            ->and(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 9, 'status' => 'atendida', 'attended_by' => $actor->id, 'attended_at' => now()])))->toBeNull();

        // Tras la baja lógica, el recuento queda libre (`RN-ACAD-190` solo cuenta las vivas).
        $alert->delete();

        expect(settingsSqlState(fn () => AttendanceAlert::create([...$base, 'absence_count' => 3])))->toBeNull();
    });
});

test('RN-ACAD-160 §5.3: la FK compuesta impide una alerta cuyo curso difiera del de su matrícula o del de su grupo', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $a = Enrollment::factory()->inGroup()->create();
        $b = Enrollment::factory()->inGroup()->create(['academic_year_id' => AcademicYear::create(['code' => '2026-2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => AcademicYearStatus::Activo])->id]);

        // 23503 = foreign_key_violation.
        expect(settingsSqlState(fn () => AttendanceAlert::create(['academic_year_id' => $a->academic_year_id, 'enrollment_id' => $b->id, 'group_id' => $a->group_id, 'absence_count' => 3, 'threshold' => 3])))->toBe('23503')
            ->and(settingsSqlState(fn () => AttendanceAlert::create(['academic_year_id' => $a->academic_year_id, 'enrollment_id' => $a->id, 'group_id' => $b->group_id, 'absence_count' => 3, 'threshold' => 3])))->toBe('23503')
            ->and(settingsSqlState(fn () => AttendanceAlert::create(['academic_year_id' => $a->academic_year_id, 'enrollment_id' => $a->id, 'group_id' => $a->group_id, 'absence_count' => 3, 'threshold' => 3])))->toBeNull();
    });
});

test('INV-001 CA-ACAD-189 ADR-033 §5: la RLS oculta ajustes y alertas de otro centro y rechaza escribir con tenant_id ajeno', function (): void {
    $other = Tenant::factory()->create();
    $mine = app(TenantContext::class)->runFor($this->tenant->id, fn () => [AttendanceSetting::factory()->create(), AttendanceAlert::factory()->create()]);
    $theirs = app(TenantContext::class)->runFor($other->id, fn () => [AttendanceSetting::factory()->create(), AttendanceAlert::factory()->create()]);

    app(TenantContext::class)->runFor($this->tenant->id, function () use ($mine, $theirs, $other): void {
        expect(AttendanceSetting::query()->pluck('id')->all())->toBe([$mine[0]->id])
            ->and(AttendanceAlert::query()->pluck('id')->all())->toBe([$mine[1]->id])
            ->and(AttendanceAlert::query()->where('public_id', $theirs[1]->public_id)->first())->toBeNull()
            ->and(DB::table('attendance_settings')->where('tenant_id', $other->id)->count())->toBe(0)
            ->and(DB::table('attendance_alerts')->where('tenant_id', $other->id)->count())->toBe(0);

        // WITH CHECK: 42501 = insufficient_privilege (política de seguridad a nivel de fila).
        expect(settingsSqlState(fn () => DB::table('attendance_settings')->insert(['tenant_id' => $other->id, 'public_id' => (string) Str::ulid()])))->toBe('42501')
            ->and(settingsSqlState(fn () => DB::table('attendance_alerts')->insert(['tenant_id' => $other->id, 'public_id' => (string) Str::ulid()])))->toBe('42501');
    });
});

test('CA-ACAD-160 RN-ACAD-160 ADR-057: con el curso cerrado, crear o atender una alerta falla en el motor; los ajustes del centro se siguen pudiendo escribir', function (): void {
    $s = Att::world('asist-alert-closed');
    $enrollment = $s['enrollments'][0];
    $alert = Att::alert($s, $enrollment, 'groupA');

    En::closeYear($s, $s['year']);

    Att::as($s, function () use ($s, $enrollment, $alert): void {
        expect(settingsSqlState(fn () => AttendanceAlert::create(['academic_year_id' => $s['year']->id, 'enrollment_id' => $enrollment, 'group_id' => $s['ids']['groupA'], 'absence_count' => 6, 'threshold' => 3])))->toBe('YC001')
            ->and(settingsSqlState(fn () => $alert->forceFill(['status' => 'atendida', 'attended_by' => $s['admin']->id, 'attended_at' => now()])->save()))->toBe('YC001')
            ->and(settingsSqlState(fn () => AttendanceSetting::create(['unjustified_absence_threshold' => 4])))->toBeNull();

        expect(AttendanceAlert::query()->count())->toBe(1)->and(AttendanceAlert::query()->value('status'))->toBe('abierta');
    });
});

test('INV-003 INV-004 INV-005 ADR-035 ADR-034 §3 §5.6: crear, atender y borrar una alerta y fijar el umbral se audita con sus alias y sin valores personales; el borrado es lógico', function (): void {
    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $setting = AttendanceSetting::create(['unjustified_absence_threshold' => 3]);
        $alert = AttendanceAlert::factory()->create();
        $user = User::factory()->create();

        $setting->forceFill(['unjustified_absence_threshold' => 5])->save();
        $alert->forceFill(['status' => 'atendida', 'attended_by' => $user->id, 'attended_at' => now()])->save();
        $alert->delete();

        $settingEvents = AuditLog::query()->where('auditable_type', 'attendance_setting')->where('auditable_id', $setting->id)->orderBy('id')->get();
        $alertEvents = AuditLog::query()->where('auditable_type', 'attendance_alert')->where('auditable_id', $alert->id)->orderBy('id')->get();

        expect($settingEvents->pluck('event')->all())->toBe(['created', 'updated'])
            ->and($alertEvents->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
            ->and(AttendanceAlert::query()->find($alert->id))->toBeNull()
            ->and(AttendanceAlert::withTrashed()->find($alert->id)->deleted_at)->not->toBeNull();
    });
});
