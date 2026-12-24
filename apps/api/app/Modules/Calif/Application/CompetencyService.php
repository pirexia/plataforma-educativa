<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * REQ-CALIF/competencias-1.16-c.md §6.1 (1.16-c1, `RN-CALIF-72` a `-74`): competencias de un catálogo y sus
 * descriptores. Toda escritura bloquea el catálogo (`CompetencyCatalogService::lockForWrite()`), que serializa las
 * comprobaciones de código único y de tope.
 */
final class CompetencyService
{
    public function __construct(
        private readonly CompetencyCatalogService $catalogs,
        private readonly CalifYears $years,
        private readonly TranslationsValidator $translations,
        private readonly CompetencyResultUsage $usage,
    ) {}

    /**
     * @param  array{code: string, name_translations: array<string, string>, position: ?int}  $input
     */
    public function create(string $catalogPublicId, array $input, User $actor): Competency
    {
        $found = $this->catalogs->find($catalogPublicId, $actor);

        return DB::transaction(function () use ($found, $input): Competency {
            $catalog = $this->catalogs->lockForWrite($found);
            $siblings = Competency::query()->where('competency_catalog_id', $catalog->id)->get();

            if ($siblings->count() >= CompetencyLimits::MAX_COMPETENCIES) {
                throw CalifErrors::invalid('competencies', 'calif.validation.too_many_items', ['max' => CompetencyLimits::MAX_COMPETENCIES]);
            }

            if ($siblings->contains('code', $input['code'])) {
                throw CalifErrors::invalid('code', 'calif.validation.code_taken');
            }

            return Competency::create([
                'academic_year_id' => $catalog->academic_year_id,
                'competency_catalog_id' => $catalog->id,
                'code' => $input['code'],
                'name_translations' => $input['name_translations'],
                'position' => $input['position'] ?? ((int) $siblings->max('position')) + 1,
            ]);
        });
    }

    /**
     * @param  array{code?: string, name_translations?: mixed, position?: int}  $input  solo las claves presentes en el `PATCH`
     */
    public function update(string $publicId, array $input, User $actor): Competency
    {
        [$found, $catalogFound] = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $catalogFound, $input): Competency {
            $catalog = $this->catalogs->lockForWrite($catalogFound);
            $competency = Competency::query()->whereKey($found->getKey())->firstOrFail();
            $changes = array_intersect_key($input, ['code' => true, 'position' => true]);

            if (isset($changes['code']) && Competency::query()->where('competency_catalog_id', $catalog->id)->where('code', $changes['code'])->whereKeyNot($competency->getKey())->exists()) {
                throw CalifErrors::invalid('code', 'calif.validation.code_taken');
            }

            if (array_key_exists('name_translations', $input)) {
                $errors = new ValidationErrorBag;
                $merged = $this->translations->validateForPatch($input['name_translations'], $competency->name_translations, 'name_translations', $errors, CompetencyLimits::MAX_NAME_LENGTH);
                $errors->throwIfAny();

                // Mismo contenido en otro orden de claves (`jsonb`) no es un cambio: ni escribe ni audita.
                if ($merged !== null && $merged != $competency->name_translations) {
                    $changes['name_translations'] = $merged;
                }
            }

            $competency->fill($changes);

            if ($competency->isDirty()) {
                $competency->save();
            }

            return $competency;
        });
    }

    public function delete(string $publicId, User $actor): void
    {
        [$found, $catalogFound] = $this->find($publicId, $actor);

        DB::transaction(function () use ($found, $catalogFound): void {
            $this->catalogs->lockForWrite($catalogFound);
            $competency = Competency::query()->whereKey($found->getKey())->firstOrFail();

            // `RN-CALIF-73`.
            if ($this->usage->existsFor([(int) $competency->id])) {
                throw CalifErrors::conflict('calif.conflict.has_results');
            }

            foreach (CompetencyDescriptor::query()->where('competency_id', $competency->id)->get() as $descriptor) {
                $descriptor->delete();
            }

            $competency->delete();
        });
    }

    /**
     * api.md §7, `PUT …/descriptors`: sincroniza el conjunto completo por `public_id`; la posición es el orden enviado y lo
     * omitido se borra (lógico). Sin cambios no escribe ni audita.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function putDescriptors(string $publicId, array $items, User $actor): Competency
    {
        [$found, $catalogFound] = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $catalogFound, $items): Competency {
            $this->catalogs->lockForWrite($catalogFound);
            $competency = Competency::query()->whereKey($found->getKey())->firstOrFail();
            $existing = CompetencyDescriptor::query()->where('competency_id', $competency->id)->get();
            $plan = $this->validatedDescriptors($items, $existing);
            $kept = array_filter(array_map(static fn (array $p): ?int => $p['descriptor']?->id, $plan));
            $keptRows = [];

            foreach ($existing as $descriptor) {
                if (in_array($descriptor->id, $kept, true)) {
                    $keptRows[] = $descriptor;
                } else {
                    $descriptor->delete();
                }
            }

            $this->renameCodes($plan, $keptRows);

            foreach ($plan as $index => $item) {
                $values = ['code' => $item['code'], 'description_translations' => $item['description'], 'position' => $index + 1];
                $descriptor = $item['descriptor'];

                if ($descriptor === null) {
                    CompetencyDescriptor::create($values + ['academic_year_id' => $competency->academic_year_id, 'competency_id' => $competency->id]);

                    continue;
                }

                if ($item['description'] == $descriptor->description_translations) {
                    unset($values['description_translations']);
                }

                $descriptor->fill($values);

                if ($descriptor->isDirty()) {
                    $descriptor->save();
                }
            }

            return $competency;
        });
    }

    /**
     * El índice único de códigos no es diferible: antes de escribir el resto se aplican los cambios de código cuyo destino
     * ya está libre; un intercambio (`A`↔`B`) necesita un código de paso, que queda en el rastro como lo que fue.
     *
     * @param  list<array{descriptor: ?CompetencyDescriptor, code: string, description: array<string, string>}>  $plan
     * @param  list<CompetencyDescriptor>  $rows  los que se conservan
     */
    private function renameCodes(array $plan, array $rows): void
    {
        $pending = [];

        foreach ($plan as $item) {
            if ($item['descriptor'] !== null && $item['descriptor']->code !== $item['code']) {
                $pending[] = [$item['descriptor'], $item['code']];
            }
        }

        while ($pending !== []) {
            $taken = array_map(static fn (CompetencyDescriptor $d): string => (string) $d->code, $rows);
            $free = array_filter($pending, static fn (array $p): bool => ! in_array($p[1], $taken, true));

            if ($free === []) {
                [$descriptor] = $pending[0];
                $descriptor->fill(['code' => '~'.substr((string) Str::ulid(), -12)])->save();

                continue;
            }

            $index = array_key_first($free);
            [$descriptor, $code] = $pending[$index];
            $descriptor->fill(['code' => $code])->save();
            array_splice($pending, $index, 1);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  Collection<int, CompetencyDescriptor>  $existing
     * @return list<array{descriptor: ?CompetencyDescriptor, code: string, description: array<string, string>}>
     */
    private function validatedDescriptors(array $items, Collection $existing): array
    {
        $byPublicId = $existing->keyBy('public_id');
        $errors = new ValidationErrorBag;
        $seen = [];
        $codes = [];
        $plan = [];

        $unknownReported = 0;

        foreach ($items as $n => $item) {
            // Una clave mal escrita no puede pasar por omisión (issue #978); el origen de plantilla es inmutable.
            foreach (CalifErrors::unknownKeys($item, ['public_id', 'code', 'description_translations'], $unknownReported) as $unknown) {
                $errors->add("descriptors.{$n}.{$unknown}", 'calif.validation.unknown_field', 'calif.validation.unknown_field');
            }

            $publicId = $item['public_id'] ?? null;
            $descriptor = null;

            if ($publicId !== null) {
                $descriptor = is_string($publicId) ? $byPublicId->get($publicId) : null;

                if ($descriptor === null || isset($seen[$descriptor->id])) {
                    $errors->add("descriptors.{$n}.public_id", 'calif.validation.parent_not_found', 'calif.validation.parent_not_found');
                } else {
                    $seen[$descriptor->id] = true;
                }
            }

            $code = Str::trim((string) $item['code']);

            if ($code === '') {
                $errors->add("descriptors.{$n}.code", 'calif.validation.required', 'calif.validation.required');
            }

            if (isset($codes[$code])) {
                $errors->add("descriptors.{$n}.code", 'calif.validation.code_taken', 'calif.validation.code_taken');
            }

            $codes[$code] = true;

            $field = "descriptors.{$n}.description_translations";
            $description = $descriptor === null
                ? $this->translations->validateForCreate($item['description_translations'] ?? null, $field, $errors, CompetencyLimits::MAX_DESCRIPTION_LENGTH)
                : $this->translations->validateForPatch($item['description_translations'] ?? null, $descriptor->description_translations, $field, $errors, CompetencyLimits::MAX_DESCRIPTION_LENGTH);

            $plan[] = ['descriptor' => $descriptor, 'code' => $code, 'description' => $description ?? []];
        }

        $errors->throwIfAny();

        return $plan;
    }

    /** @return array{Competency, CompetencyCatalog} */
    private function find(string $publicId, User $actor): array
    {
        $competency = Competency::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $competency->academic_year_id, $actor);
        $catalog = CompetencyCatalog::query()->whereKey($competency->competency_catalog_id)->first() ?? throw ApiException::notFound();

        return [$competency, $catalog];
    }
}
