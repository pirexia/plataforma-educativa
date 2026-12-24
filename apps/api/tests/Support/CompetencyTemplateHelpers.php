<?php

namespace Tests\Support;

use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\CalifTestHelpers as Calif;

/**
 * REQ-CALIF-001 (1.16-c1 T2): plantillas **de prueba** (`tests/Support/competency-templates/`, no son textos del BOE) y
 * centro para los endpoints del catálogo.
 */
final class CompetencyTemplateHelpers
{
    public const FIXTURE = __DIR__.'/competency-templates/eso.v1.json';

    /** @return array<string, mixed> */
    public static function template(): array
    {
        return json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Deja esas plantillas como las publicadas fuera de producción, en un directorio temporal propio.
     *
     * @param  array<string, mixed>  ...$templates
     */
    public static function publish(array ...$templates): string
    {
        $directory = sys_get_temp_dir().'/competency-templates-'.bin2hex(random_bytes(6));
        mkdir($directory);

        foreach ($templates as $template) {
            file_put_contents("{$directory}/{$template['stage']}.v{$template['version']}.json", json_encode($template, JSON_THROW_ON_ERROR));
        }

        config(['calif.competency_templates.test_path' => $directory]);
        app()->forgetScopedInstances();

        return $directory;
    }

    public static function unpublish(): void
    {
        foreach (glob(sys_get_temp_dir().'/competency-templates-*') ?: [] as $directory) {
            array_map(unlink(...), glob("{$directory}/*.json") ?: []);
            rmdir($directory);
        }
    }

    /**
     * `Calif::config()` más una escala cualitativa del curso (`cual`).
     *
     * @return array<string, mixed>
     */
    public static function centre(string $slug): array
    {
        $s = Calif::config($slug);
        $s['cual'] = Calif::send($s, 'POST', '/grading-scales', Scales::qualitative($s['year']->public_id))->assertCreated()->json('public_id');

        return $s;
    }

    /** Catálogo de la etapa ESO; devuelve su `public_id`. */
    public static function catalog(array $s): string
    {
        return Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level']])->assertCreated()->json('public_id');
    }
}
