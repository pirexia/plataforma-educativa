<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/funcional.md §5.1 (`RN-INF-04`, `-08`), 1.18-a1: regla de ratio por tramo y curso. Bajar el máximo por debajo de
 * la ocupación se admite: aquí no se cuentan matrículas.
 */
final class InfantRatioRuleService
{
    public function __construct(private readonly InfYears $years) {}

    /**
     * @param  array{academic_year: string, age_band: string, max_students_per_group: int, legal_reference: string}  $input
     */
    public function create(array $input, User $actor): InfantRatioRule
    {
        try {
            return DB::transaction(function () use ($input, $actor): InfantRatioRule {
                $year = $this->years->fromBody($input['academic_year'], $actor)
                    ?? throw InfErrors::invalid('academic_year', 'inf.validation.academic_year_not_found');
                $this->years->lockForShare($year->id);

                if (InfantRatioRule::query()->where('academic_year_id', $year->id)->where('age_band', $input['age_band'])->exists()) {
                    throw InfErrors::invalid('age_band', 'inf.validation.rule_already_exists');
                }

                return InfantRatioRule::create([...$input, 'academic_year_id' => $year->id]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw InfErrors::invalid('age_band', 'inf.validation.rule_already_exists');
            }

            throw $e;
        }
    }

    public function find(string $publicId, User $actor): InfantRatioRule
    {
        $row = InfantRatioRule::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $row->academic_year_id, $actor);

        return $row;
    }

    /**
     * @param  array{max_students_per_group?: int, legal_reference?: string}  $changes
     */
    public function update(string $publicId, array $changes, User $actor): InfantRatioRule
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $changes): InfantRatioRule {
            $this->years->lockForShare((int) $found->academic_year_id);
            $row = InfantRatioRule::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();
            $row->fill($changes)->save();

            return $row;
        });
    }

    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $this->years->lockForShare((int) $found->academic_year_id);
            InfantRatioRule::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail()->delete();
        });
    }
}
