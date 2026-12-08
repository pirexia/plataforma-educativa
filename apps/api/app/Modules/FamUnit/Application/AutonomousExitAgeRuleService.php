<?php

namespace App\Modules\FamUnit\Application;

use App\Modules\FamUnit\Domain\Models\AutonomousExitAgeRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §4, §5 (`REQ-FAM-UNIT-005`): edad mínima de salida autónoma por etapa. `infantil` y los
 * códigos desconocidos no admiten regla (`OPEN-PRL-06` A). Borrado lógico (`INV-004`); escrituras por instancia (AR-15).
 */
final class AutonomousExitAgeRuleService
{
    private const UNIQUE_INDEX = 'autonomous_exit_age_rules_tenant_stage_unique';

    /** @return Collection<int, AutonomousExitAgeRule> en el orden del catálogo de etapas */
    public function all(): Collection
    {
        return AutonomousExitAgeRule::query()->get()
            ->sortBy(static fn (AutonomousExitAgeRule $rule): int => (int) array_search($rule->stage, AutonomousExitAgeRule::STAGES, true))
            ->values();
    }

    public function assertStageAllowed(string $stage): void
    {
        if (! in_array($stage, AutonomousExitAgeRule::STAGES, true)) {
            throw FamUnitErrors::invalid('stage', 'fam_unit.autonomous_exit.stage_not_allowed');
        }
    }

    /** Crea o actualiza la regla de la etapa (idempotente). */
    public function put(string $stage, int $minAgeYears): AutonomousExitAgeRule
    {
        $this->assertStageAllowed($stage);

        try {
            return $this->write($stage, $minAgeYears);
        } catch (QueryException $e) {
            // Dos altas simultáneas de la misma etapa: la segunda actualiza la que acaba de nacer.
            if (($e->errorInfo[0] ?? null) === '23505' && str_contains($e->getMessage(), self::UNIQUE_INDEX)) {
                return $this->write($stage, $minAgeYears);
            }

            throw $e;
        }
    }

    /** `404` si no hay regla viva con ese identificador en el centro. */
    public function delete(string $publicId): void
    {
        DB::transaction(function () use ($publicId): void {
            AutonomousExitAgeRule::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail()->delete();
        });
    }

    private function write(string $stage, int $minAgeYears): AutonomousExitAgeRule
    {
        return DB::transaction(function () use ($stage, $minAgeYears): AutonomousExitAgeRule {
            $rule = AutonomousExitAgeRule::query()->where('stage', $stage)->lockForUpdate()->first()
                ?? new AutonomousExitAgeRule(['stage' => $stage]);
            $rule->min_age_years = $minAgeYears;
            $rule->save();

            return $rule;
        });
    }
}
