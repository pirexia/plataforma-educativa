<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Inf\Application\InfantCycleAuthorizationService;
use App\Modules\Inf\Application\InfantCycleLevelService;
use App\Modules\Inf\Application\InfantGroupService;
use App\Modules\Inf\Application\InfantRatioExceptionService;
use App\Modules\Inf\Application\InfantRatioRuleService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;

/**
 * REQ-SEED bloque `inf` (`funcional.md §16.3`): la etapa 0-3 marcada como primer ciclo, el tramo de cada grupo y una regla
 * de ratio ficticia por tramo (`RN-SEED-48`), por los servicios de `inf` (`RN-SEED-14`). Va antes de `alumnado` para que el
 * veto de ratio actúe al matricular. De `1.18-a2`: la autorización administrativa del ciclo y una excepción de ratio
 * concedida y anulada (rastro visible sin ampliar el máximo de ningún grupo); los registros de ratio los produce la
 * aplicación al consumir una excepción y aquí no se siembran.
 *
 * El máximo de cada tramo es el del grupo en el catálogo (8, 12 y 16), que el reparto
 * de `AcademicPlan` no supera y llena en la primera línea (`CA-SEED-049`).
 */
final class InfBlock implements SeedBlock
{
    public function __construct(
        private readonly InfantCycleLevelService $cycles,
        private readonly InfantGroupService $bands,
        private readonly InfantRatioRuleService $rules,
        private readonly InfantCycleAuthorizationService $authorizations,
        private readonly InfantRatioExceptionService $exceptions,
    ) {}

    public function code(): string
    {
        return 'inf';
    }

    public function moduleCode(): string
    {
        return 'inf';
    }

    public function previousBlocks(): array
    {
        return ['estructura'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return 1;
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $actor = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();
        $start = (int) $context->referenceYear;
        $year = (string) DB::table('academic_years')->where('tenant_id', $context->tenantId)->where('code', $start.'-'.($start + 1))->value('public_id');
        $level = (string) $this->of($context, 'education_levels')->where('code', 'INF03')->value('public_id');

        $this->cycles->create(['academic_year' => $year, 'education_level' => $level, 'age_cutoff_date' => "{$start}-12-31"], $actor);

        $groups = $this->of($context, 'groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
            ->whereIn('c.code', array_keys(AcademicCatalog::INFANT_BANDS))->orderBy('groups.code')
            ->get(['groups.public_id', 'c.code as course']);

        foreach ($groups as $group) {
            $this->bands->create(['group' => $group->public_id, 'age_band' => AcademicCatalog::INFANT_BANDS[$group->course]], $actor);
        }

        foreach (AcademicCatalog::courses('INF03') as $course) {
            $this->rules->create(['academic_year' => $year, 'age_band' => AcademicCatalog::INFANT_BANDS[$course['code']], 'max_students_per_group' => $course['max'], 'legal_reference' => AcademicCatalog::RATIO_REFERENCE], $actor);
        }

        $this->authorizations->create(['valid_from' => "{$start}-09-01"] + AcademicCatalog::CYCLE_AUTHORIZATION);
        $grant = $this->exceptions->grant(['group' => (string) $groups->first()->public_id, 'justification' => AcademicCatalog::RATIO_EXCEPTION_REASON], $actor);
        $this->exceptions->cancel((string) $grant->public_id, AcademicCatalog::RATIO_EXCEPTION_CANCELLATION, $actor);

        return [
            'infant_cycle_levels' => 1, 'infant_groups' => $groups->count(), 'infant_ratio_rules' => count(AcademicCatalog::INFANT_BANDS),
            'infant_cycle_authorizations' => 1, 'infant_ratio_exceptions' => 2,
        ];
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $rows = fn (Builder $query): array => $query->get()->map(fn (object $row): array => (array) $row)->all();

        return [
            'authorizations' => $rows($this->of($context, 'infant_cycle_authorizations')->orderBy('reference')->select(['reference', 'issuing_body', 'valid_from', 'valid_until', 'notes'])),
            'exceptions' => $rows(DB::table('infant_ratio_exceptions as e')->join('groups as g', 'g.id', '=', 'e.group_id')
                ->where('e.tenant_id', $context->tenantId)->orderBy('g.code')->orderBy('e.kind')->select(['g.code as group', 'e.kind', 'e.justification'])),
            'cycle_levels' => $rows($this->of($context, 'infant_cycle_levels')->join('education_levels as l', 'l.id', '=', 'infant_cycle_levels.education_level_id')
                ->orderBy('l.code')->select(['l.code as level', 'age_cutoff_date'])),
            'groups' => $rows($this->of($context, 'infant_groups')->join('groups as g', 'g.id', '=', 'infant_groups.group_id')
                ->orderBy('g.code')->select(['g.code as group', 'age_band'])),
            'rules' => $rows($this->of($context, 'infant_ratio_rules')->orderBy('age_band')->select(['age_band', 'max_students_per_group', 'legal_reference'])),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $rules = $this->of($context, 'infant_ratio_rules')->get(['age_band', 'max_students_per_group', 'legal_reference'])->keyBy('age_band');
        $banded = $this->of($context, 'infant_groups')->pluck('age_band', 'group_id');
        $planned = array_filter(AcademicPlan::groups($context->profile(), $context->studentCount), fn (array $g): bool => $g['level'] === 'INF03');

        if ($this->of($context, 'infant_cycle_levels')->count() !== 1) {
            $found[] = 'inf.cycle_level';
        }

        if ($banded->count() !== count($planned)) {
            $found[] = 'inf.group_without_band';
        }

        if ($rules->count() !== count(AcademicCatalog::INFANT_BANDS) || $rules->contains(fn (object $r): bool => $r->legal_reference !== AcademicCatalog::RATIO_REFERENCE)) {
            $found[] = 'inf.rules';
        }

        if ($this->of($context, 'infant_cycle_authorizations')->count() !== 1) {
            $found[] = 'inf.authorization';
        }

        // Una concesión y su anulación: ninguna excepción queda abierta.
        $exceptions = DB::table('infant_ratio_exceptions')->where('tenant_id', $context->tenantId)->orderBy('kind')->pluck('kind')->all();

        if ($exceptions !== ['anulacion', 'concesion']) {
            $found[] = 'inf.exceptions';
        }

        // Todas las matrículas vivas, sea cual sea su estado o fecha: cota de la ocupación en cualquier día.
        foreach ($banded as $groupId => $band) {
            if ($this->of($context, 'enrollments')->where('group_id', $groupId)->count() > ($rules[$band]->max_students_per_group ?? 0)) {
                $found[] = 'inf.ratio_exceeded';
            }
        }

        return $found;
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
