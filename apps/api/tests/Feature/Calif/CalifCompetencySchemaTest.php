<?php

use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-001 (1.16-c1 T1), competencias-1.16-c.md §5, RN-CALIF-70, -72, -73, CA-CALIF-110, ADR-057, INV-001, INV-003,
// INV-004, INV-015: restricciones del motor, disparador de curso cerrado, aislamiento y auditoría del catálogo de competencias.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** SQLSTATE de la escritura, en un punto de guardado propio; `null` si entra. */
function competencySqlState(array $s, Closure $write): ?string
{
    try {
        Calif::as($s, fn () => DB::transaction($write));
    } catch (QueryException $e) {
        return $e->getCode();
    }

    return null;
}

test('CA-CALIF-110 RN-CALIF-70: un catálogo vivo por etapa; borrado, se puede crear otro', function (): void {
    $s = Calif::world('calif-comp-unique');
    ['catalog' => $catalog] = Calif::competencies($s);
    $make = fn () => CompetencyCatalog::create(['academic_year_id' => $s['year']->id, 'education_level_id' => $s['ids']['level']]);

    expect(competencySqlState($s, $make))->toBe('23505');
    Calif::as($s, fn () => CompetencyCatalog::query()->findOrFail($catalog->id)->delete());
    expect(competencySqlState($s, $make))->toBeNull();
});

test('CA-CALIF-110 RN-CALIF-72: código de 1 a 20 y único entre los vivos de su padre; posición, origen de plantilla y traducciones', function (): void {
    $s = Calif::world('calif-comp-checks');
    ['competency' => $competency, 'descriptor' => $descriptor] = Calif::competencies($s);
    $rows = ['competencies' => $competency->id, 'competency_descriptors' => $descriptor->id];

    foreach ($rows as $table => $id) {
        $update = fn (array $values): Closure => fn () => DB::table($table)->where('id', $id)->update($values);
        $translations = $table === 'competencies' ? 'name_translations' : 'description_translations';

        expect(competencySqlState($s, $update(['code' => ''])))->toBe('23514', $table)
            ->and(competencySqlState($s, $update(['code' => str_repeat('a', 21)])))->toBe('23514', $table)
            ->and(competencySqlState($s, $update(['code' => str_repeat('a', 20)])))->toBeNull($table)
            ->and(competencySqlState($s, $update(['position' => 0])))->toBe('23514', $table)
            ->and(competencySqlState($s, $update(['template_key' => 'clave'])))->toBe('23514', $table)
            ->and(competencySqlState($s, $update(['template_version' => 1])))->toBe('23514', $table)
            ->and(competencySqlState($s, $update(['template_key' => 'clave', 'template_version' => 1])))->toBeNull($table)
            ->and(competencySqlState($s, $update([$translations => '{}'])))->toBe('23514', $table);
    }

    $again = fn (string $model, array $body): Closure => fn () => $model::create($body);
    $year = $s['year']->id;

    expect(competencySqlState($s, $again(Competency::class, ['academic_year_id' => $year, 'competency_catalog_id' => $competency->competency_catalog_id, 'code' => str_repeat('a', 20), 'name_translations' => ['es-ES' => 'Otra'], 'position' => 2])))->toBe('23505')
        ->and(competencySqlState($s, $again(CompetencyDescriptor::class, ['academic_year_id' => $year, 'competency_id' => $competency->id, 'code' => str_repeat('a', 20), 'description_translations' => ['es-ES' => 'Otro'], 'position' => 2])))->toBe('23505');
});

test('CA-CALIF-110 INV-001: las FK compuestas impiden un padre de otro curso académico o de otro centro', function (): void {
    $s = Calif::world('calif-comp-fk');
    $planning = En::planningYear($s);
    $other = Calif::world('calif-comp-fk-b');
    ['catalog' => $otherCatalog, 'competency' => $otherCompetency] = Calif::competencies($other);
    $year = $s['year']->id;
    $level = $s['ids']['level'];
    $catalog = fn (array $overrides): Closure => fn () => CompetencyCatalog::create($overrides + ['academic_year_id' => $year, 'education_level_id' => $level]);
    $planningLevel = Api::row($s['tenant'], 'education_levels', $planning['api']['level'])->id;

    expect(competencySqlState($s, $catalog(['education_level_id' => $planningLevel])))->toBe('23503')
        ->and(competencySqlState($s, $catalog(['education_level_id' => $other['ids']['level']])))->toBe('23503')
        ->and(competencySqlState($s, $catalog(['grading_scale_id' => $other['ids']['scale']])))->toBe('23503')
        ->and(competencySqlState($s, fn () => Competency::create(['academic_year_id' => $year, 'competency_catalog_id' => $otherCatalog->id, 'code' => 'X', 'name_translations' => ['es-ES' => 'X'], 'position' => 1])))->toBe('23503')
        ->and(competencySqlState($s, fn () => CompetencyDescriptor::create(['academic_year_id' => $year, 'competency_id' => $otherCompetency->id, 'code' => 'X', 'description_translations' => ['es-ES' => 'X'], 'position' => 1])))->toBe('23503');
});

test('CA-CALIF-110 INV-001: RLS no deja ver ni escribir las filas del otro centro', function (): void {
    $a = Calif::world('calif-comp-iso-a');
    $b = Calif::world('calif-comp-iso-b');
    Calif::competencies($a);
    Calif::competencies($b);

    foreach (['competency_catalogs', 'competencies', 'competency_descriptors'] as $table) {
        expect(Calif::as($a, fn (): int => DB::table($table)->count()))->toBe(1, $table)
            ->and(Calif::as($a, fn (): int => DB::table($table)->where('tenant_id', $b['tenant']->id)->count()))->toBe(0, $table)
            ->and(Calif::as($a, fn (): int => DB::table($table)->where('tenant_id', $b['tenant']->id)->update(['updated_at' => now()])))->toBe(0, $table);
    }
});

test('CA-CALIF-110 ADR-057: en un curso cerrado el motor rechaza altas, cambios y borrados de las tres tablas', function (): void {
    $s = Calif::world('calif-comp-closed');
    ['catalog' => $catalog, 'competency' => $competency] = Calif::competencies($s);
    En::closeYear($s, $s['year']);
    $year = $s['year']->id;

    foreach (['competency_catalogs', 'competencies', 'competency_descriptors'] as $table) {
        expect(competencySqlState($s, fn () => DB::table($table)->update(['updated_at' => now()])))->toBe('YC001', $table)
            ->and(competencySqlState($s, fn () => DB::table($table)->delete()))->toBe('YC001', $table);
    }

    expect(competencySqlState($s, fn () => Competency::create(['academic_year_id' => $year, 'competency_catalog_id' => $catalog->id, 'code' => 'CP', 'name_translations' => ['es-ES' => 'Otra'], 'position' => 2])))->toBe('YC001')
        ->and(competencySqlState($s, fn () => CompetencyDescriptor::create(['academic_year_id' => $year, 'competency_id' => $competency->id, 'code' => 'CP1', 'description_translations' => ['es-ES' => 'Otro'], 'position' => 2])))->toBe('YC001');
});

test('CA-CALIF-100 INV-003 INV-004: alta, cambio y borrado lógico del catálogo quedan auditados con su valor', function (): void {
    $s = Calif::world('calif-comp-audit');
    ['catalog' => $catalog, 'competency' => $competency, 'descriptor' => $descriptor] = Calif::competencies($s);

    Calif::as($s, function () use ($competency, $descriptor): void {
        $competency->fill(['name_translations' => ['es-ES' => 'Nombre cambiado de prueba']])->save();
        $descriptor->fill(['description_translations' => ['es-ES' => str_repeat('a', 257)]])->save();
        $descriptor->delete();
    });

    foreach (['competency_catalog', 'competency', 'competency_descriptor'] as $alias) {
        expect(Alum::audit($s['tenant'], $alias, 'created'))->toHaveCount(1, $alias);
    }

    expect(json_encode(Alum::audit($s['tenant'], 'competency', 'updated')))->toContain('Nombre cambiado de prueba')
        ->and(json_encode(Alum::audit($s['tenant'], 'competency_descriptor', 'updated')))->toContain('oversized')
        ->and(Alum::audit($s['tenant'], 'competency_descriptor', 'deleted'))->toHaveCount(1)
        ->and(Calif::as($s, fn (): int => DB::table('competency_descriptors')->whereNotNull('deleted_at')->count()))->toBe(1)
        ->and(Calif::as($s, fn (): int => CompetencyCatalog::query()->findOrFail($catalog->id)->competencies()->count()))->toBe(1);
});
