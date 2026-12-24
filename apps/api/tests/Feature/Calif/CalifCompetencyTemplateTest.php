<?php

use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplateSource;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\JsonCompetencyTemplateSource;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Infrastructure\TenantSettingsCache;
use App\Support\I18n\Locales;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\CompetencyTemplateHelpers as Templates;

// REQ-CALIF-001 (1.16-c1 T2), competencias-1.16-c.md §4 y §6.2: RN-CALIF-80 a -87, CA-CALIF-102 a -106 y -108, INV-003,
// INV-009, INV-015. Todas las plantillas de aquí son **de prueba**, no textos del BOE.

beforeEach(function (): void {
    // Aunque un E2E haya dejado ficheros en `storage/`, cada test parte sin sustitución.
    config(['calif.competency_templates.test_path' => sys_get_temp_dir().'/competency-templates-none']);
});

afterEach(function (): void {
    Templates::unpublish();
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return array<string, mixed> */
function importInto(array $s, string $catalog): array
{
    return Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/template-import")->assertOk()->json();
}

function califSetLocales(array $s, string $default, array $active): void
{
    Calif::as($s, function () use ($default, $active): void {
        TenantSetting::query()->firstOrFail()->forceFill(['default_locale' => $default, 'active_locales' => $active])->save();
        // `TenantSettingsCache` solo se invalida desde los controladores de ajustes.
        app(TenantSettingsCache::class)->forget();
    });
}

test('CA-CALIF-102 RN-CALIF-80 RN-CALIF-81: la primera importación añade todo con clave y versión; la segunda no escribe ni audita', function (): void {
    Templates::publish(Templates::template());
    $s = Templates::centre('calif-imp-once');
    califSetLocales($s, 'es-ES', ['es-ES', 'en']);
    $catalog = Templates::catalog($s);

    expect(importInto($s, $catalog))->toBe(['added' => 9, 'unchanged' => 0, 'skipped_deleted' => [], 'code_conflicts' => [], 'changed_in_template' => []]);

    $detail = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->assertOk()->json();
    expect(array_column($detail['competencies'], 'code'))->toBe(['PRB-A', 'PRB-B', 'PRB-C'])
        ->and($detail['competencies'][0]['template_key'])->toBe('prb_a')
        ->and($detail['competencies'][0]['template_version'])->toBe(1)
        ->and($detail['competencies'][0]['descriptors'][1]['template_key'])->toBe('prb_a2')
        ->and(array_keys($detail['competencies'][0]['name_translations']))->toEqualCanonicalizing(['es-ES', 'en']);

    $audits = Scales::auditCount($s['tenant']);
    expect(Scales::audit($s['tenant'], 'competency', 'created'))->toHaveCount(3)
        ->and(importInto($s, $catalog))->toBe(['added' => 0, 'unchanged' => 9, 'skipped_deleted' => [], 'code_conflicts' => [], 'changed_in_template' => []])
        ->and(Scales::auditCount($s['tenant']))->toBe($audits);
});

test('CA-CALIF-103 RN-CALIF-81 RN-CALIF-82: lo editado, lo borrado y lo propio siguen igual al reimportar', function (): void {
    Templates::publish(Templates::template());
    $s = Templates::centre('calif-imp-keep');
    $catalog = Templates::catalog($s);
    importInto($s, $catalog);
    $competencies = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json('competencies');

    Calif::send($s, 'PATCH', "/competencies/{$competencies[0]['public_id']}", ['name_translations' => ['es-ES' => 'Nombre adaptado']])->assertOk();
    Calif::send($s, 'DELETE', "/competencies/{$competencies[1]['public_id']}")->assertNoContent();
    Calif::send($s, 'PUT', "/competencies/{$competencies[2]['public_id']}/descriptors", ['descriptors' => []])->assertOk();
    Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'PROPIA', 'name_translations' => ['es-ES' => 'Del centro']])->assertCreated();
    $before = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json();

    expect(importInto($s, $catalog))->toBe(['added' => 0, 'unchanged' => 4, 'skipped_deleted' => ['PRB-B', 'PRB-C1', 'PRB-C2'], 'code_conflicts' => [], 'changed_in_template' => []])
        ->and(Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json())->toBe($before)
        ->and($before['competencies'][0]['name'])->toBe('Nombre adaptado');
});

test('CA-CALIF-104 RN-CALIF-84: una versión nueva no cambia nada al desplegarse; al importar añade lo nuevo e informa del resto', function (): void {
    $v1 = Templates::template();
    Templates::publish($v1);
    $s = Templates::centre('calif-imp-version');
    $catalog = Templates::catalog($s);
    importInto($s, $catalog);
    $before = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json();

    $v2 = $v1;
    $v2['version'] = 2;
    $v2['competencies'][0]['name']['es-ES'] = 'PRUEBA · Competencia 1 cambiada';
    array_splice($v2['competencies'], 2, 1);
    $v2['competencies'][] = ['key' => 'prb_d', 'code' => 'PRB-D', 'name' => ['es-ES' => 'PRUEBA · Competencia 4'], 'descriptors' => []];
    Templates::publish($v1, $v2);

    expect(Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json())->toBe($before);
    Calif::send($s, 'GET', '/competency-templates?stage=eso')->assertOk()->assertJsonPath('data.0.version', 2);

    expect(importInto($s, $catalog))->toBe(['added' => 1, 'unchanged' => 6, 'skipped_deleted' => [], 'code_conflicts' => [], 'changed_in_template' => ['PRB-A', 'PRB-C', 'PRB-C1', 'PRB-C2']]);

    $after = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json('competencies');
    expect(array_column($after, 'code'))->toBe(['PRB-A', 'PRB-B', 'PRB-C', 'PRB-D'])
        ->and($after[0]['name'])->toBe('PRUEBA · Competencia 1')
        ->and($after[3]['template_version'])->toBe(2);
});

test('CA-CALIF-105 RN-CALIF-85: sin el idioma por defecto no se importa nada; con él, solo los idiomas activos', function (): void {
    $without = Templates::template();

    foreach ($without['competencies'] as &$competency) {
        unset($competency['name']['de']);

        foreach ($competency['descriptors'] as &$descriptor) {
            unset($descriptor['description']['de']);
        }
    }
    unset($competency, $descriptor);

    Templates::publish($without);
    $s = Templates::centre('calif-imp-locale');
    $catalog = Templates::catalog($s);
    califSetLocales($s, 'de', ['es-ES', 'de']);

    Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/template-import")->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.template_locale_missing');
    expect(Tt::count($s['tenant'], 'competencies', false))->toBe(0)->and(Tt::count($s['tenant'], 'competency_descriptors', false))->toBe(0);

    Templates::publish(Templates::template());
    expect(importInto($s, $catalog)['added'])->toBe(9);
    $first = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json('competencies.0');
    expect(array_keys($first['name_translations']))->toEqualCanonicalizing(['es-ES', 'de'])
        ->and(array_keys($first['descriptors'][0]['description_translations']))->toEqualCanonicalizing(['es-ES', 'de']);
});

test('CA-CALIF-106 RN-CALIF-80 RN-CALIF-83: el código propio gana y consta; sin plantilla para la etapa, 409', function (): void {
    Templates::publish(Templates::template());
    $s = Templates::centre('calif-imp-conflict');
    $catalog = Templates::catalog($s);
    Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'PRB-A', 'name_translations' => ['es-ES' => 'Del centro']])->assertCreated();

    expect(importInto($s, $catalog))->toBe(['added' => 6, 'unchanged' => 0, 'skipped_deleted' => [], 'code_conflicts' => ['PRB-A'], 'changed_in_template' => []]);
    $competencies = Calif::send($s, 'GET', "/competency-catalogs/{$catalog}")->json('competencies');
    expect($competencies[0]['name'])->toBe('Del centro')->and($competencies[0]['descriptors'])->toBe([]);

    $fp = Calif::send($s, 'POST', '/education-levels', ['academic_year' => $s['year']->public_id, 'code' => 'FP', 'name_translations' => ['es-ES' => 'FP'], 'stage' => 'fp', 'regime' => 'concertado'])->assertCreated()->json('public_id');
    $other = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $fp])->assertCreated()->json('public_id');
    Calif::send($s, 'POST', "/competency-catalogs/{$other}/template-import")->assertStatus(409)
        ->assertJsonPath('errors.conflict.0.code', 'calif.conflict.template_not_available');
});

test('RN-CALIF-86 RN-CALIF-72: si la importación pasara de 30 competencias no escribe nada', function (): void {
    Templates::publish(Templates::template());
    $s = Templates::centre('calif-imp-cap');
    $catalog = Templates::catalog($s);

    foreach (range(1, 28) as $i) {
        Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => "C{$i}", 'name_translations' => ['es-ES' => 'n']])->assertCreated();
    }

    $response = Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/template-import")->assertStatus(422);
    expect(Scales::errorCode($response, 'competencies'))->toBe('calif.validation.too_many_items')
        ->and(Tt::count($s['tenant'], 'competencies', false))->toBe(28)
        ->and(Tt::count($s['tenant'], 'competency_descriptors', false))->toBe(0);
});

test('RN-CALIF-87: la plantilla se consulta con norma, fecha y avisos; el de traducción solo fuera de es-ES', function (): void {
    Templates::publish(Templates::template());
    $s = Templates::centre('calif-imp-show');

    $es = Calif::send($s, 'GET', '/competency-templates')->assertOk()
        ->assertJsonPath('data.0.stage', 'eso')->assertJsonPath('data.0.version', 1)
        ->assertJsonPath('data.0.norm', 'PLANTILLA DE PRUEBA (no es un texto del BOE)')
        ->assertJsonPath('data.0.version_date', '2026-12-23')
        ->assertJsonCount(3, 'data.0.competencies')->json('data.0.notices');
    expect($es)->toBe([__('calif.templates.notice_regions', [], 'es')]);

    califSetLocales($s, 'es-ES', ['es-ES', 'en']);
    Calif::as($s, fn () => $s['admin']->person->forceFill(['locale' => 'en'])->save());
    resetSessionState();
    $en = test()->actingAs($s['admin'])->getJson(coreApiUrl($s['tenant']->slug, '/competency-templates'), ['Accept-Language' => 'en'])->assertOk()->json('data.0');
    expect($en['notices'])->toBe([__('calif.templates.notice_regions', [], 'en'), __('calif.templates.notice_unofficial', [], 'en')])
        ->and($en['competencies'][0]['name_locale'])->toBe('en');

    Calif::send($s, 'GET', '/competency-templates?stage=primaria')->assertOk()->assertJsonPath('data', []);
});

test('CA-CALIF-108: cada fichero publicado está completo, verificado y en los cuatro idiomas', function (): void {
    $published = glob(config('calif.competency_templates.path').'/*.json') ?: [];

    foreach ($published as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        expect(JsonCompetencyTemplateSource::problems($data, basename($file)))->toBe([], basename($file));

        foreach ($data['competencies'] as $competency) {
            expect(array_keys($competency['name']))->toEqualCanonicalizing(Locales::VOCABULARY);

            foreach ($competency['descriptors'] as $descriptor) {
                expect(array_keys($descriptor['description']))->toEqualCanonicalizing(Locales::VOCABULARY);
            }
        }
    }

    // El comprobador muerde: sin marca de verificación, clave o código repetidos, nombre de fichero equivocado.
    $good = Templates::template();
    expect(JsonCompetencyTemplateSource::problems($good, 'eso.v1.json'))->toBe([])
        ->and(JsonCompetencyTemplateSource::problems(array_diff_key($good, ['verified_on' => 1]), 'eso.v1.json'))->toContain('falta verified_on')
        ->and(JsonCompetencyTemplateSource::problems($good, 'eso.v2.json'))->not->toBe([]);

    // La SPA pinta la URL de la norma como enlace: solo `https` (issue #1071).
    foreach (['javascript:alert(1)', 'http://www.boe.es/x', 'HTTPS://www.boe.es/x'] as $url) {
        expect(JsonCompetencyTemplateSource::problems(['url' => $url] + $good, 'eso.v1.json'))->toContain('url no es https');
    }

    $repeated = $good;
    $repeated['competencies'][1]['key'] = $repeated['competencies'][0]['key'];
    $repeated['competencies'][1]['code'] = $repeated['competencies'][0]['code'];
    expect(JsonCompetencyTemplateSource::problems($repeated, 'eso.v1.json'))->toHaveCount(2);

    // Sin verificar, no se publica ni se puede importar.
    Templates::publish(array_diff_key($good, ['verified_on' => 1]));
    expect(app(CompetencyTemplateSource::class)->latest())->toBe([]);
});

test('CA-CALIF-108: la sustitución de pruebas no existe fuera de local y testing', function (): void {
    $directory = Templates::publish(Templates::template());
    $source = new JsonCompetencyTemplateSource;

    foreach (['production', 'staging'] as $environment) {
        app()->detectEnvironment(fn (): string => $environment);
        expect($source->directory())->toBe(config('calif.competency_templates.path'));
    }

    app()->detectEnvironment(fn (): string => 'testing');
    expect($source->directory())->toBe($directory);
});

test('CA-CALIF-108 RN-CALIF-80: las tres plantillas del BOE se publican con sus 34, 34 y 38 descriptores', function (): void {
    $latest = (new JsonCompetencyTemplateSource)->latest();

    expect(array_keys($latest))->toBe(['bachillerato', 'eso', 'primaria'])
        ->and(array_map(fn ($t): array => [count($t->competencies), array_sum(array_map(fn (array $c): int => count($c['descriptors']), $t->competencies))], $latest))
        ->toBe(['bachillerato' => [8, 38], 'eso' => [8, 34], 'primaria' => [8, 34]]);
});
