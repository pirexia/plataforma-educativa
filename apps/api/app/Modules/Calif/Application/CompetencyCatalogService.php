<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §6.1 (1.16-c1, `RN-CALIF-70`, `-71`, `-73`): catálogo de competencias de una etapa.
 *
 * Bloqueos, en este orden: curso → etapa → escala (`FOR SHARE`) en el alta, como `GradingScaleAssignmentService`: `acad`
 * consulta sus vetos con la etapa o la escala `FOR UPDATE`. **Toda escritura de un catálogo existente** (también de sus
 * competencias, descriptores e importación) es curso `FOR SHARE` → catálogo `FOR UPDATE` → escala `FOR SHARE`
 * (`lockForWrite()`, `RN-CALIF-86`, `-93`).
 */
final class CompetencyCatalogService
{
    public function __construct(
        private readonly CalifYears $years,
        private readonly EducationLevelDirectory $levels,
        private readonly GradingScaleDirectory $scales,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly CompetencyResultUsage $usage,
    ) {}

    public function find(string $publicId, User $actor): CompetencyCatalog
    {
        $catalog = CompetencyCatalog::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $catalog->academic_year_id, $actor);

        return $catalog;
    }

    /** Dentro de una transacción: relee el catálogo bloqueado; borrado entretanto ⇒ `404`. */
    public function lockForWrite(CompetencyCatalog $catalog): CompetencyCatalog
    {
        $this->sharedLock->lockForShareById((int) $catalog->academic_year_id) ?? throw ApiException::notFound();

        return CompetencyCatalog::query()->whereKey($catalog->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{education_level: string, grading_scale: ?string}  $input
     */
    public function create(array $input, User $actor): CompetencyCatalog
    {
        try {
            return DB::transaction(function () use ($input, $actor): CompetencyCatalog {
                $notFound = fn (): ApiException => CalifErrors::invalid('education_level', 'calif.validation.parent_not_found');
                $level = $this->levels->findByPublicId($input['education_level']);

                if ($level === null || ! $this->years->isReadable($level->academicYearId, $actor)) {
                    throw $notFound();
                }

                $this->sharedLock->lockForShareById($level->academicYearId) ?? throw $notFound();
                $this->levels->lockAliveForShare($level->id) ?? throw $notFound();
                $scale = $input['grading_scale'] === null ? null : $this->lockedScale($input['grading_scale'], $level->academicYearId);

                if (CompetencyCatalog::query()->where('education_level_id', $level->id)->exists()) {
                    throw $this->exists();
                }

                return CompetencyCatalog::create([
                    'academic_year_id' => $level->academicYearId,
                    'education_level_id' => $level->id,
                    'grading_scale_id' => $scale?->id,
                ]);
            });
        } catch (QueryException $e) {
            // `CA-CALIF-100`: dos altas a la vez las separa el índice único parcial; nunca `500`.
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw $this->exists();
            }

            throw $e;
        }
    }

    /**
     * @param  array{grading_scale?: ?string}  $input  solo las claves presentes en el `PATCH`; `null` quita la escala
     */
    public function update(string $publicId, array $input, User $actor): CompetencyCatalog
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $input): CompetencyCatalog {
            $catalog = $this->lockForWrite($found);

            if (! array_key_exists('grading_scale', $input)) {
                return $catalog;
            }

            $scaleId = $input['grading_scale'] === null ? null : $this->lockedScale($input['grading_scale'], (int) $catalog->academic_year_id)->id;

            if ($scaleId !== ($catalog->grading_scale_id === null ? null : (int) $catalog->grading_scale_id)) {
                // `RN-CALIF-71`: con valoraciones puestas, la escala no se cambia ni se quita.
                if ($this->usage->existsFor($this->competencyIds($catalog))) {
                    throw CalifErrors::conflict('calif.conflict.scale_in_use');
                }

                $catalog->fill(['grading_scale_id' => $scaleId])->save();
            }

            return $catalog;
        });
    }

    /** `RN-CALIF-73`: el borrado lógico arrastra competencias y descriptores, por instancia (`AR-15`). */
    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $catalog = $this->lockForWrite($found);
            $competencies = Competency::query()->where('competency_catalog_id', $catalog->id)->get();

            if ($this->usage->existsFor($this->competencyIds($catalog))) {
                throw CalifErrors::conflict('calif.conflict.has_results');
            }

            foreach (CompetencyDescriptor::query()->whereIn('competency_id', $competencies->modelKeys())->get() as $descriptor) {
                $descriptor->delete();
            }

            foreach ($competencies as $competency) {
                $competency->delete();
            }

            $catalog->delete();
        });
    }

    /** @return list<int> */
    private function competencyIds(CompetencyCatalog $catalog): array
    {
        return array_values(Competency::query()->where('competency_catalog_id', $catalog->id)->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    private function exists(): ApiException
    {
        return CalifErrors::invalid('education_level', 'calif.validation.catalog_exists');
    }

    /** `RN-CALIF-71`: escala viva del mismo curso, bloqueada `FOR SHARE`, y cualitativa. */
    private function lockedScale(string $publicId, int $academicYearId): GradingScaleSummary
    {
        $found = $this->scales->findByPublicId($publicId);
        $scale = $found !== null && $found->academicYearId === $academicYearId ? $this->scales->lockAliveForShare($found->id) : null;

        if ($scale === null) {
            throw CalifErrors::invalid('grading_scale', 'calif.validation.parent_not_found');
        }

        if ($scale->scaleType !== 'cualitativa') {
            throw CalifErrors::invalid('grading_scale', 'calif.validation.scale_not_qualitative');
        }

        return $scale;
    }
}
