<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Calif\Http\Requests\IndexCompetencyTemplatesRequest;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplate;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplateSource;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\I18n\TranslationResolver;
use Illuminate\Http\JsonResponse;

/**
 * REQ-CALIF/competencias-1.16-c.md §7, `RN-CALIF-87`: la última versión publicada de cada plantilla, con su norma y los
 * avisos traducidos. No escribe nada ni toca datos del centro.
 */
class CompetencyTemplatesController extends CalifController
{
    public function index(IndexCompetencyTemplatesRequest $request, CompetencyTemplateSource $source, TenantSettingsReader $settings): JsonResponse
    {
        $stages = $request->list('stage');
        $found = array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true);
        $requested = is_string($found) ? $found : null;
        $default = $settings->defaultLocale();
        $notices = [__('calif.templates.notice_regions')];

        // Los textos en inglés, alemán y francés no son oficiales: el BOE solo publica en español.
        if ($requested !== null && $requested !== 'es-ES') {
            $notices[] = __('calif.templates.notice_unofficial');
        }

        $text = static function (string $field, array $translations) use ($requested, $default): array {
            $resolved = TranslationResolver::resolve($translations, $requested, $default);

            return [$field => $resolved->text ?? '', "{$field}_locale" => $resolved?->locale, "{$field}_translations" => $translations];
        };

        $data = array_values(array_map(static fn (CompetencyTemplate $t): array => [
            'stage' => $t->stage,
            'version' => $t->version,
            'norm' => $t->norm,
            'annex' => $t->annex,
            'url' => $t->url,
            'consulted_on' => $t->consultedOn,
            'version_date' => $t->versionDate,
            'notices' => $notices,
            'competencies' => array_map(static fn (array $c): array => [
                'key' => $c['key'],
                'code' => $c['code'],
                ...$text('name', $c['name']),
                'descriptors' => array_map(static fn (array $d): array => [
                    'key' => $d['key'],
                    'code' => $d['code'],
                    ...$text('description', $d['description']),
                ], $c['descriptors']),
            ], $t->competencies),
        ], array_filter($source->latest(), static fn (CompetencyTemplate $t): bool => $stages === [] || in_array($t->stage, $stages, true))));

        return response()->json(['data' => $data]);
    }
}
