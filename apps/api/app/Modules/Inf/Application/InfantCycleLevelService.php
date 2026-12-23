<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\EducationLevelDirectory;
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

    public function update(string $publicId, ?string $cutoff, User $actor): InfantCycleLevel
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $cutoff, $actor): InfantCycleLevel {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantCycleLevel::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($cutoff !== null) {
                $this->assertCutoffInYear($cutoff, $this->years->forRow((int) $row->academic_year_id, $actor));
                $row->fill(['age_cutoff_date' => $cutoff])->save();
            }

            return $row;
        });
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
