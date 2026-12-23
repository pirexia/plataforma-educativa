<?php

use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-001 (1.18-a2), datos.md §1.4 y §1.5, funcional.md §13.2.2 punto 6, CA-INF-010, RN-INF-07, -09, INV-001, INV-003,
// INV-015: las dos tablas de solo anexar.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> un grupo con tramo, una matrícula y los ids internos */
function infTables(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    $enrollment = Inf::enroll($s, $s['groupA'], 'Primero');

    return $s + [
        'ids' => [
            'year' => (int) $s['year']->id,
            'groupA' => (int) Api::row($s['tenant'], 'groups', $s['groupA'])->id,
            'groupB' => (int) Api::row($s['tenant'], 'groups', $s['groupB'])->id,
            'enrollment' => (int) Api::row($s['tenant'], 'enrollments', $enrollment)->id,
        ],
    ];
}

/** Ejecuta `$fn` en una transacción (punto de guardado) del centro, para que un fallo no contamine el resto del test. */
function infInTenant(array $s, Closure $fn): mixed
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn () => DB::transaction($fn));
}

/** @param  array<string, mixed>  $overrides */
function infGrant(array $s, array $overrides = []): InfantRatioException
{
    return infInTenant($s, fn () => InfantRatioException::create($overrides + [
        'academic_year_id' => $s['ids']['year'], 'group_id' => $s['ids']['groupA'], 'kind' => 'concesion', 'justification' => 'Justificación ficticia',
    ]));
}

/** @param  array<string, mixed>  $overrides */
function infRecord(array $s, array $overrides = []): InfantRatioRecord
{
    return infInTenant($s, fn () => InfantRatioRecord::create($overrides + [
        'academic_year_id' => $s['ids']['year'], 'group_id' => $s['ids']['groupA'], 'record_date' => '2026-10-01', 'age_band' => '1-2',
        'active_enrollments' => 1, 'max_allowed' => null, 'exception_places' => 0, 'exceeded' => false,
    ]));
}

function infSqlState(Closure $fn): ?string
{
    try {
        $fn();
    } catch (QueryException $e) {
        return $e->errorInfo[0] ?? null;
    }

    return null;
}

test('CA-INF-010: ni la excepción ni el registro diario admiten UPDATE ni DELETE, ni con el rol de aplicación ni con el de plataforma', function (): void {
    $s = infTables('inf-append');
    $grant = infGrant($s);
    $record = infRecord($s);

    foreach (['infant_ratio_exceptions' => $grant->id, 'infant_ratio_records' => $record->id] as $table => $id) {
        expect(infSqlState(fn () => infInTenant($s, fn () => DB::table($table)->where('id', $id)->update(['created_at' => now()]))))->toBe('42501', "{$table} update")
            ->and(infSqlState(fn () => infInTenant($s, fn () => DB::table($table)->where('id', $id)->delete())))->toBe('42501', "{$table} delete")
            ->and(infSqlState(fn () => DB::connection('pgsql_platform')->table($table)->where('id', $id)->update(['created_at' => now()])))->toBe('42501', "{$table} update plataforma")
            ->and(infSqlState(fn () => DB::connection('pgsql_platform')->table($table)->where('id', $id)->delete()))->toBe('42501', "{$table} delete plataforma");
    }

    expect(fn () => infInTenant($s, fn () => $grant->update(['justification' => 'Otra'])))->toThrow(LogicException::class)
        ->and(fn () => infInTenant($s, fn () => $record->delete()))->toThrow(LogicException::class);
});

test('CA-INF-010 datos.md §1.4: coherencia por tipo, longitud, un solo desenlace por concesión y sin apuntar a la concesión de otro grupo', function (): void {
    $s = infTables('inf-append-checks');
    $grant = infGrant($s);
    $enrollment = $s['ids']['enrollment'];
    $use = ['kind' => 'consumo', 'grant_id' => $grant->id, 'enrollment_id' => $enrollment, 'justification' => null];

    foreach ([
        'sin justificación' => ['justification' => null],
        'justificación en blanco' => ['justification' => '   '],
        'justificación larga' => ['justification' => str_repeat('a', 1001)],
        'concesión con grant' => ['grant_id' => $grant->id],
        'concesión con matrícula' => ['enrollment_id' => $enrollment],
        'consumo sin concesión' => ['kind' => 'consumo', 'enrollment_id' => $enrollment, 'justification' => null],
        'consumo sin matrícula' => ['kind' => 'consumo', 'grant_id' => $grant->id, 'justification' => null],
        'consumo con justificación' => ['kind' => 'consumo', 'grant_id' => $grant->id, 'enrollment_id' => $enrollment],
        'anulación sin motivo' => ['kind' => 'anulacion', 'grant_id' => $grant->id, 'justification' => null],
        'tipo desconocido' => ['kind' => 'otro'],
    ] as $case => $overrides) {
        expect(infSqlState(fn () => infGrant($s, $overrides)))->toBe('23514', $case);
    }

    // Consumo que apunta a la concesión de otro grupo.
    expect(infSqlState(fn () => infGrant($s, ['group_id' => $s['ids']['groupB']] + $use)))->toBe('23503');

    infGrant($s, $use);
    expect(infSqlState(fn () => infGrant($s, ['kind' => 'anulacion', 'grant_id' => $grant->id, 'justification' => 'Motivo ficticio'])))->toBe('23505')
        ->and(infGrant($s, ['justification' => str_repeat('a', 1000)])->exists)->toBeTrue();
});

test('CA-INF-010 RN-INF-09: un registro por grupo y fecha, con sus CHECK', function (): void {
    $s = infTables('inf-record-checks');
    infRecord($s);

    expect(infSqlState(fn () => infRecord($s)))->toBe('23505')
        ->and(infRecord($s, ['record_date' => '2026-10-02'])->exists)->toBeTrue()
        ->and(infSqlState(fn () => infRecord($s, ['record_date' => '2026-10-03', 'age_band' => '3-4'])))->toBe('23514')
        ->and(infSqlState(fn () => infRecord($s, ['record_date' => '2026-10-03', 'active_enrollments' => -1])))->toBe('23514')
        ->and(infSqlState(fn () => infRecord($s, ['record_date' => '2026-10-03', 'exception_places' => -1])))->toBe('23514');
});

test('CA-INF-010 INV-003 datos.md §5: el alta se audita sin la justificación ni la matrícula', function (): void {
    $s = infTables('inf-append-audit');
    $grant = infGrant($s, ['justification' => 'Texto que no debe auditarse']);
    infGrant($s, ['kind' => 'consumo', 'grant_id' => $grant->id, 'enrollment_id' => $s['ids']['enrollment'], 'justification' => null]);
    infRecord($s, ['active_enrollments' => 7]);

    $exceptions = Scales::audit($s['tenant'], 'infant_ratio_exception', 'created');
    $records = Scales::audit($s['tenant'], 'infant_ratio_record', 'created');
    $dump = json_encode($exceptions->map->getAttributes()->all());

    expect($exceptions)->toHaveCount(2)
        ->and($records)->toHaveCount(1)
        ->and($dump)->toContain('concesion')->not->toContain('Texto que no debe auditarse')
        ->and(json_encode($records->first()->getAttributes()))->toContain('7');
});

test('INV-001 CA-INF-010: otro centro no ve las excepciones ni los registros del primero', function (): void {
    $s = infTables('inf-append-a');
    infGrant($s);
    infRecord($s);
    $other = Inf::world('inf-append-b');

    expect(infInTenant($other, fn () => InfantRatioException::query()->count() + InfantRatioRecord::query()->count()))->toBe(0)
        ->and(infInTenant($other, fn () => DB::table('infant_ratio_exceptions')->count() + DB::table('infant_ratio_records')->count()))->toBe(0);
});
