<?php

namespace App\Modules\Calif\Infrastructure\CompetencyTemplates;

use App\Modules\Calif\Application\CalifInput;
use App\Modules\Calif\Application\CompetencyLimits;
use App\Support\I18n\Locales;
use Illuminate\Support\Facades\Log;

/**
 * REQ-CALIF/competencias-1.16-c.md §4 (1.16-c1, `OPEN-CALIF-39` = A): ficheros `<etapa>.v<N>.json` versionados en el
 * módulo. Un fichero sin verificar o mal formado **no se publica** (§3.3): se ignora y se anota en el registro.
 *
 * Plantillas de prueba (solo E2E y Pest): en los entornos `local` y `testing`, y en ninguno más, si el directorio de
 * sustitución (`calif.competency_templates.test_path`) tiene algún `.json`, se leen **solo** esos. En producción y en
 * *staging* (`APP_ENV=production`) esa ruta no se mira, y los ficheros de prueba no viajan en la imagen (`tests/`).
 */
final class JsonCompetencyTemplateSource implements CompetencyTemplateSource
{
    private const NON_PRODUCTION = ['local', 'testing'];

    /** @var array<string, array<int, CompetencyTemplate>>|null por etapa y versión */
    private ?array $loaded = null;

    public function latest(): array
    {
        $latest = [];

        foreach ($this->load() as $stage => $versions) {
            $latest[$stage] = $versions[max(array_keys($versions))];
        }

        ksort($latest);

        return $latest;
    }

    public function find(string $stage, int $version): ?CompetencyTemplate
    {
        return $this->load()[$stage][$version] ?? null;
    }

    /** El directorio del que se lee: el del módulo o, fuera de producción, el de sustitución si tiene ficheros. */
    public function directory(): string
    {
        $override = (string) config('calif.competency_templates.test_path');

        if ($override !== '' && app()->environment(self::NON_PRODUCTION) && (glob($override.'/*.json') ?: []) !== []) {
            return $override;
        }

        return (string) config('calif.competency_templates.path');
    }

    /**
     * `CA-CALIF-108`: lo que impide publicar un fichero. Vacío si se puede.
     *
     * @return list<string>
     */
    public static function problems(mixed $data, string $fileName): array
    {
        if (! is_array($data)) {
            return ['no es un objeto JSON'];
        }

        $problems = [];

        foreach (['stage', 'norm', 'annex', 'url', 'consulted_on', 'version_date', 'verified_on'] as $field) {
            if (! self::isText($data[$field] ?? null, 500)) {
                $problems[] = "falta {$field}";
            }
        }

        // La SPA la pinta como enlace y Vue no filtra esquemas (issue #1071).
        if (is_string($data['url'] ?? null) && ! str_starts_with($data['url'], 'https://')) {
            $problems[] = 'url no es https';
        }

        $version = $data['version'] ?? null;
        $stage = is_string($data['stage'] ?? null) ? $data['stage'] : '';

        if (! is_int($version) || $version < 1) {
            $problems[] = 'version no es un entero positivo';
        } elseif ($fileName !== "{$stage}.v{$version}.json") {
            $problems[] = 'el nombre del fichero no es <etapa>.v<versión>.json';
        }

        $competencies = $data['competencies'] ?? null;

        if (! is_array($competencies) || ! array_is_list($competencies) || $competencies === [] || count($competencies) > CompetencyLimits::MAX_COMPETENCIES) {
            return [...$problems, 'competencies: lista de 1 a '.CompetencyLimits::MAX_COMPETENCIES];
        }

        $keys = [];
        $codes = [];

        foreach ($competencies as $n => $competency) {
            $at = "competencies.{$n}";
            $competency = is_array($competency) ? $competency : [];
            $problems = [...$problems, ...self::elementProblems($competency, $at, 'name', CompetencyLimits::MAX_NAME_LENGTH, $keys, $codes)];
            $descriptors = $competency['descriptors'] ?? null;

            if (! is_array($descriptors) || ! array_is_list($descriptors) || count($descriptors) > CompetencyLimits::MAX_DESCRIPTORS) {
                $problems[] = "{$at}.descriptors: lista de hasta ".CompetencyLimits::MAX_DESCRIPTORS;

                continue;
            }

            $descriptorCodes = [];

            foreach ($descriptors as $d => $descriptor) {
                $problems = [...$problems, ...self::elementProblems(is_array($descriptor) ? $descriptor : [], "{$at}.descriptors.{$d}", 'description', CompetencyLimits::MAX_DESCRIPTION_LENGTH, $keys, $descriptorCodes)];
            }
        }

        return $problems;
    }

    /**
     * @param  array<mixed>  $element
     * @param  array<string, true>  $keys  claves vistas en el fichero
     * @param  array<string, true>  $codes  códigos vistos bajo el mismo padre
     * @return list<string>
     */
    private static function elementProblems(array $element, string $at, string $textField, int $maxLength, array &$keys, array &$codes): array
    {
        $problems = [];
        $key = $element['key'] ?? null;
        $code = $element['code'] ?? null;

        if (! is_string($key) || ! self::isText($key, 100) || isset($keys[$key])) {
            $problems[] = "{$at}.key: falta o está repetida";
        } else {
            $keys[$key] = true;
        }

        if (! is_string($code) || ! self::isText($code, CompetencyLimits::MAX_CODE_LENGTH) || isset($codes[$code])) {
            $problems[] = "{$at}.code: falta, pasa de 20 o está repetido";
        } else {
            $codes[$code] = true;
        }

        $texts = $element[$textField] ?? null;

        if (! is_array($texts) || ! isset($texts[Locales::PRODUCT_FALLBACK])) {
            return [...$problems, "{$at}.{$textField}: falta es-ES"];
        }

        foreach ($texts as $locale => $text) {
            if (! Locales::isKnown((string) $locale) || ! self::isText($text, $maxLength)) {
                $problems[] = "{$at}.{$textField}.{$locale}: idioma o texto no válido";
            }
        }

        return $problems;
    }

    /** Cadena no vacía, sin espacios en los extremos ni controles y dentro del límite. */
    private static function isText(mixed $value, int $maxLength): bool
    {
        return is_string($value) && $value !== '' && trim($value) === $value && CalifInput::isSafeText($value) && mb_strlen($value) <= $maxLength;
    }

    /** @return array<string, array<int, CompetencyTemplate>> */
    private function load(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $this->loaded = [];

        foreach (glob($this->directory().'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $problems = self::problems($data, basename($file));

            if ($problems !== []) {
                Log::warning('calif.competency_template_not_published', ['file' => basename($file), 'problems' => array_slice($problems, 0, 5)]);

                continue;
            }

            $this->loaded[$data['stage']][$data['version']] = new CompetencyTemplate(
                $data['stage'], $data['version'], $data['norm'], $data['annex'], $data['url'],
                $data['consulted_on'], $data['version_date'], $data['verified_on'], $data['competencies'],
            );
        }

        return $this->loaded;
    }
}
