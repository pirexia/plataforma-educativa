<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Support\Api\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/funcional.md §4.1, §5.1 (`RN-INF-01`, `-02`, `-12`), 1.18-a1: marca de primer ciclo.
 *
 * Bloqueos: curso (`FOR SHARE`) → etapa de `acad` (`FOR SHARE`, en el alta) → marca (`FOR UPDATE`, en cambio y baja;
 * `FOR SHARE` al dar tramo a un grupo). El borrado de la etapa en `acad` la bloquea `FOR UPDATE` antes de consultar los
 * vetos, así que marcar y borrar a la vez no puede dejar marcada una etapa borrada (`CA-INF-017`).
 */
final class InfantCycleLevelService
{
    public function __construct(
        private readonly InfYears $years,
        private readonly EducationLevelDirectory $levels,
        private readonly GroupDirectory $groups,
        private readonly GradingScaleDirectory $scales,
    ) {}

    /**
     * @param  array{academic_year: string, education_level: string, age_cutoff_date: string}  $input
     */
    public function create(array $input, User $actor): InfantCycleLevel
    {
        try {
            return DB::transaction(function () use ($input, $actor): InfantCycleLevel {
                $year = $this->years->fromBody($input['academic_year'], $actor)
                    ?? throw InfErrors::invalid('academic_year', 'inf.validation.academic_year_not_found');
                $this->years->lockForShare($year->id);

                $level = $this->levels->findByPublicId($input['education_level']);
                $level = $level !== null && $level->academicYearId === $year->id ? $this->levels->lockAliveForShare($level->id) : null;

                if ($level === null) {
                    throw InfErrors::invalid('education_level', 'inf.validation.education_level_not_found');
                }

                if ($level->stage !== 'infantil' || $level->regime !== 'privado') {
                    throw InfErrors::invalid('education_level', 'inf.validation.level_not_first_cycle');
                }

                $this->assertCutoffInYear($input['age_cutoff_date'], $year);

                if (InfantCycleLevel::query()->where('education_level_id', $level->id)->exists()) {
                    throw InfErrors::invalid('education_level', 'inf.validation.level_already_marked');
                }

                return InfantCycleLevel::create([
                    'academic_year_id' => $year->id,
                    'education_level_id' => $level->id,
                    'age_cutoff_date' => $input['age_cutoff_date'],
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw InfErrors::invalid('education_level', 'inf.validation.level_already_marked');
            }

            throw $e;
        }
    }

    public function find(string $publicId, User $actor): InfantCycleLevel
    {
        $row = InfantCycleLevel::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $row->academic_year_id, $actor);

        return $row;
    }

    /**
     * `development_scale` (1.18-c, `OPEN-INF-09`): escala **cualitativa**, viva y del mismo curso; `null` la quita. No altera
     * los informes ya creados, que guardan la suya.
     *
     * @param  array{cutoff?: string, development_scale?: ?string}  $changes  solo las claves presentes en el `PATCH`
     */
    public function update(string $publicId, array $changes, User $actor): InfantCycleLevel
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $changes, $actor): InfantCycleLevel {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantCycleLevel::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if (array_key_exists('cutoff', $changes)) {
                $this->assertCutoffInYear($changes['cutoff'], $this->years->forRow((int) $row->academic_year_id, $actor));
                $row->fill(['age_cutoff_date' => $changes['cutoff']]);
            }

            if (array_key_exists('development_scale', $changes)) {
                $row->development_scale_id = $changes['development_scale'] === null
                    ? null : $this->developmentScale($changes['development_scale'], (int) $row->academic_year_id);
            }

            $row->save();

            return $row;
        });
    }

    private function developmentScale(string $publicId, int $academicYearId): int
    {
        $invalid = fn (string $code) => InfErrors::invalid('development_scale', $code);
        $found = $this->scales->findByPublicId($publicId) ?? throw $invalid('inf.validation.scale_not_found');
        $scale = $this->scales->lockAliveForShare($found->id) ?? throw $invalid('inf.validation.scale_not_found');

        if ($scale->academicYearId !== $academicYearId || $scale->scaleType !== 'cualitativa') {
            throw $invalid('inf.validation.scale_not_qualitative');
        }

        return $scale->id;
    }

    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantCycleLevel::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($this->hasBandedGroups($row)) {
                throw InfErrors::conflict('inf.conflict.level_has_groups');
            }

            $row->delete();
        });
    }

    private function hasBandedGroups(InfantCycleLevel $row): bool
    {
        $groupIds = InfantGroup::query()->where('academic_year_id', $row->academic_year_id)->pluck('group_id')
            ->map(static fn ($id): int => (int) $id)->all();

        foreach ($this->groups->findManyById(array_values($groupIds)) as $group) {
            if ($group->educationLevelId === (int) $row->education_level_id) {
                return true;
            }
        }

        return false;
    }

    private function assertCutoffInYear(string $date, AcademicYearSummary $year): void
    {
        $cutoff = CarbonImmutable::createFromFormat('!Y-m-d', $date) ?? throw ApiException::notFound();

        if ($cutoff->toDateString() < $year->startsOn->toDateString() || $cutoff->toDateString() > $year->endsOn->toDateString()) {
            throw InfErrors::invalid('age_cutoff_date', 'inf.validation.cutoff_outside_academic_year');
        }
    }
}
