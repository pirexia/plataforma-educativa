<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplate;
use App\Modules\Calif\Infrastructure\CompetencyTemplates\CompetencyTemplateSource;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\Api\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §6.2 (1.16-c1, `RN-CALIF-80` a `-86`): importa la última versión publicada de la
 * plantilla de la etapa. **Solo añade**: lo que existe o se borró no se toca. Todo o nada, con el catálogo bloqueado
 * `FOR UPDATE`, y por instancia (`AR-15`). Repetirlo no escribe ni audita.
 */
final class CompetencyTemplateImportService
{
    public function __construct(
        private readonly CompetencyCatalogService $catalogs,
        private readonly CompetencyTemplateSource $templates,
        private readonly EducationLevelDirectory $levels,
        private readonly TenantSettingsReader $settings,
    ) {}

    /**
     * `added` y `unchanged` cuentan elementos (competencias y descriptores); el resto son códigos.
     *
     * @return array{added: int, unchanged: int, skipped_deleted: list<string>, code_conflicts: list<string>, changed_in_template: list<string>}
     */
    public function import(string $publicId, User $actor): array
    {
        $found = $this->catalogs->find($publicId, $actor);

        return DB::transaction(function () use ($found): array {
            $catalog = $this->catalogs->lockForWrite($found);
            $levelId = (int) $catalog->education_level_id;
            $level = $this->levels->findManyById([$levelId])[$levelId] ?? throw ApiException::notFound();
            $template = $this->templates->latest()[$level->stage] ?? throw CalifErrors::conflict('calif.conflict.template_not_available');
            $this->assertHasDefaultLocale($template);

            return $this->apply($catalog, $template);
        });
    }

    /** `RN-CALIF-85`: antes de escribir nada, todo texto de la plantilla está en el idioma por defecto del centro. */
    private function assertHasDefaultLocale(CompetencyTemplate $template): void
    {
        $default = $this->settings->defaultLocale();

        foreach ($template->competencies as $competency) {
            $complete = isset($competency['name'][$default]);

            foreach ($competency['descriptors'] as $descriptor) {
                $complete = $complete && isset($descriptor['description'][$default]);
            }

            if (! $complete) {
                throw CalifErrors::conflict('calif.conflict.template_locale_missing', ['locale' => $default]);
            }
        }
    }

    /**
     * @return array{added: int, unchanged: int, skipped_deleted: list<string>, code_conflicts: list<string>, changed_in_template: list<string>}
     */
    private function apply(CompetencyCatalog $catalog, CompetencyTemplate $template): array
    {
        $active = array_flip($this->settings->activeLocales());
        $rows = Competency::query()->withTrashed()->where('academic_year_id', $catalog->academic_year_id)->where('competency_catalog_id', $catalog->id)->orderBy('id')->get();
        $descriptorRows = CompetencyDescriptor::query()->withTrashed()->where('academic_year_id', $catalog->academic_year_id)->whereIn('competency_id', $rows->modelKeys())->orderBy('id')->get()->groupBy('competency_id');
        $result = ['added' => 0, 'unchanged' => 0, 'skipped_deleted' => [], 'code_conflicts' => [], 'changed_in_template' => []];
        $live = $rows->reject(static fn (Competency $c): bool => $c->trashed());
        $total = $live->count();
        $position = (int) $live->max('position');

        foreach ($template->competencies as $source) {
            $ofKey = $rows->where('template_key', $source['key']);
            $competency = $ofKey->first(static fn (Competency $c): bool => ! $c->trashed());

            if ($competency !== null) {
                $result['unchanged']++;
            } elseif ($ofKey->isNotEmpty()) {
                // `RN-CALIF-82`: lo borrado no reaparece.
                $result['skipped_deleted'][] = $source['code'];

                continue;
            } elseif ($live->contains('code', $source['code'])) {
                // `RN-CALIF-83`: gana el elemento del centro.
                $result['code_conflicts'][] = $source['code'];

                continue;
            } else {
                if (++$total > CompetencyLimits::MAX_COMPETENCIES) {
                    throw CalifErrors::invalid('competencies', 'calif.validation.too_many_items', ['max' => CompetencyLimits::MAX_COMPETENCIES]);
                }

                $competency = Competency::create([
                    'academic_year_id' => $catalog->academic_year_id,
                    'competency_catalog_id' => $catalog->id,
                    'code' => $source['code'],
                    'name_translations' => array_intersect_key($source['name'], $active),
                    'position' => ++$position,
                    'template_key' => $source['key'],
                    'template_version' => $template->version,
                ]);
                $result['added']++;
            }

            $this->applyDescriptors($competency, $descriptorRows->get($competency->id, collect()), $source['descriptors'], $template->version, $active, $result);
        }

        $result['changed_in_template'] = $this->changedInTemplate($template, $live, $descriptorRows->flatten(1)->reject(static fn (CompetencyDescriptor $d): bool => $d->trashed()));

        return $result;
    }

    /**
     * @param  Collection<int, CompetencyDescriptor>  $rows  los de la competencia, borrados incluidos
     * @param  list<array{key: string, code: string, description: array<string, string>}>  $sources
     * @param  array<string, int>  $active
     * @param  array{added: int, unchanged: int, skipped_deleted: list<string>, code_conflicts: list<string>, changed_in_template: list<string>}  $result
     */
    private function applyDescriptors(Competency $competency, Collection $rows, array $sources, int $version, array $active, array &$result): void
    {
        $live = $rows->reject(static fn (CompetencyDescriptor $d): bool => $d->trashed());
        $total = $live->count();
        $position = (int) $live->max('position');

        foreach ($sources as $source) {
            $ofKey = $rows->where('template_key', $source['key']);

            if ($ofKey->contains(static fn (CompetencyDescriptor $d): bool => ! $d->trashed())) {
                $result['unchanged']++;
            } elseif ($ofKey->isNotEmpty()) {
                $result['skipped_deleted'][] = $source['code'];
            } elseif ($live->contains('code', $source['code'])) {
                $result['code_conflicts'][] = $source['code'];
            } else {
                if (++$total > CompetencyLimits::MAX_DESCRIPTORS) {
                    throw CalifErrors::invalid('descriptors', 'calif.validation.too_many_items', ['max' => CompetencyLimits::MAX_DESCRIPTORS]);
                }

                CompetencyDescriptor::create([
                    'academic_year_id' => $competency->academic_year_id,
                    'competency_id' => $competency->id,
                    'code' => $source['code'],
                    'description_translations' => array_intersect_key($source['description'], $active),
                    'position' => ++$position,
                    'template_key' => $source['key'],
                    'template_version' => $version,
                ]);
                $result['added']++;
            }
        }
    }

    /**
     * `RN-CALIF-84`: códigos de los elementos vivos importados de una versión anterior cuyo texto o código cambió en la
     * plantilla, o que ya no están. Se compara plantilla con plantilla, no con lo que el centro haya editado.
     *
     * @param  Collection<int, Competency>  $competencies
     * @param  Collection<int, CompetencyDescriptor>  $descriptors
     * @return list<string>
     */
    private function changedInTemplate(CompetencyTemplate $template, Collection $competencies, Collection $descriptors): array
    {
        $current = $this->elements($template);
        $previous = [];
        $changed = [];

        foreach ($competencies->concat($descriptors->values()) as $row) {
            $version = $row->template_version;

            if ($row->template_key === null || $version === null || (int) $version >= $template->version) {
                continue;
            }

            $previous[$version] ??= ($old = $this->templates->find($template->stage, (int) $version)) === null ? [] : $this->elements($old);
            $kind = $row instanceof Competency ? 'competency' : 'descriptor';
            $before = $previous[$version]["{$kind}:{$row->template_key}"] ?? null;

            if ($before === null) {
                continue;
            }

            $after = $current["{$kind}:{$row->template_key}"] ?? null;

            if ($after === null) {
                $changed[] = $before['code'];
            } elseif ($after['code'] !== $before['code'] || array_intersect_key($after['text'], $before['text']) != array_intersect_key($before['text'], $after['text'])) {
                $changed[] = $after['code'];
            }
        }

        return array_values(array_unique($changed));
    }

    /** @return array<string, array{code: string, text: array<string, string>}> por «tipo:clave» */
    private function elements(CompetencyTemplate $template): array
    {
        $elements = [];

        foreach ($template->competencies as $competency) {
            $elements["competency:{$competency['key']}"] = ['code' => $competency['code'], 'text' => $competency['name']];

            foreach ($competency['descriptors'] as $descriptor) {
                $elements["descriptor:{$descriptor['key']}"] = ['code' => $descriptor['code'], 'text' => $descriptor['description']];
            }
        }

        return $elements;
    }
}
