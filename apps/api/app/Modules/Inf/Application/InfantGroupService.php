<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Domain\Models\InfantGroup;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/funcional.md §4.1, §5.1 (`RN-INF-03`), 1.18-a1: tramo de cada grupo.
 *
 * Bloqueos: curso (`FOR SHARE`) → grupo de `acad` (`FOR SHARE`, contra su borrado) → marca de la etapa (`FOR SHARE`, contra
 * desmarcarla). `RN-INF-12` (`409 age_band_in_use`, 1.18-b, -c y -d): con partes, informes o planes vivos en el grupo no se cambia ni se quita el tramo.
 * La fila del tramo va `FOR UPDATE`: quien escriba partes debe tomarla `FOR SHARE` antes (§13.3.2 punto 4).
 */
final class InfantGroupService
{
    public function __construct(
        private readonly InfYears $years,
        private readonly GroupDirectory $groups,
        private readonly DailyLogReader $dailyLogs,
        private readonly AdaptationPlanReader $adaptationPlans,
        private readonly DevelopmentReportReader $reports,
    ) {}

    /**
     * @param  array{group: string, age_band: string}  $input
     */
    public function create(array $input, User $actor): InfantGroup
    {
        try {
            return DB::transaction(function () use ($input, $actor): InfantGroup {
                $notFound = fn () => InfErrors::invalid('group', 'inf.validation.group_not_found');
                $group = $this->groups->findByPublicId($input['group']);

                if ($group === null || ! $this->years->isReadable($group->academicYearId, $actor)) {
                    throw $notFound();
                }

                $this->years->lockForShare($group->academicYearId);
                $group = $this->groups->lockAliveForShare($group->id) ?? throw $notFound();

                $marked = InfantCycleLevel::query()->where('education_level_id', $group->educationLevelId)->sharedLock()->first();

                if ($marked === null) {
                    throw InfErrors::invalid('group', 'inf.validation.group_not_in_first_cycle');
                }

                if (InfantGroup::query()->where('group_id', $group->id)->exists()) {
                    throw InfErrors::invalid('group', 'inf.validation.group_already_banded');
                }

                return InfantGroup::create([
                    'academic_year_id' => $group->academicYearId,
                    'group_id' => $group->id,
                    'age_band' => $input['age_band'],
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw InfErrors::invalid('group', 'inf.validation.group_already_banded');
            }

            throw $e;
        }
    }

    public function find(string $publicId, User $actor): InfantGroup
    {
        $row = InfantGroup::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $row->academic_year_id, $actor);

        return $row;
    }

    public function update(string $publicId, string $ageBand, User $actor): InfantGroup
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $ageBand): InfantGroup {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantGroup::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($row->age_band !== $ageBand) {
                $this->assertBandNotInUse($row);
            }

            $row->fill(['age_band' => $ageBand])->save();

            return $row;
        });
    }

    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantGroup::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();
            $this->assertBandNotInUse($row);
            $row->delete();
        });
    }

    private function assertBandNotInUse(InfantGroup $row): void
    {
        if ($this->dailyLogs->liveCountOfGroup((int) $row->group_id) > 0
            || $this->adaptationPlans->liveCountOfGroup((int) $row->group_id) > 0
            || $this->reports->liveCountOfGroup((int) $row->group_id) > 0) {
            throw InfErrors::conflict('inf.conflict.age_band_in_use');
        }
    }
}
