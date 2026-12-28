<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Application\AdaptationPlanService;
use App\Support\Authorization\PermissionResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use RuntimeException;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;
use Tests\Support\Seed\FrozenClock;

/**
 * REQ-SEED bloque `adaptacion_infantil` (`REQ-INF/funcional.md §13.5.5`, 1.18-d, `REQ-INF-004`): en cada grupo 0-3, planes de
 * adaptación de los primeros días lectivos del curso para varios alumnos, por los servicios de `inf` (`RN-SEED-14`) y con la
 * tutora del grupo como actora: publicados con evolución y uno en borrador. Textos de catálogo ficticio, sin nada sanitario
 * (`RN-INF-23`). Bloque propio para no cambiar la huella de `agenda_infantil`. Solo corre donde `inf` está contratado.
 */
final class AdaptacionInfantilBlock implements DatedSeedBlock
{
    private const DAYS = 5;

    private const PLANS_PER_GROUP = 3;

    public function __construct(
        private readonly AdaptationPlanService $plans,
        private readonly PermissionResolver $permissions,
        private readonly EnrollmentRoster $roster,
        private readonly TenantSettingsReader $settings,
    ) {}

    public function code(): string
    {
        return 'adaptacion_infantil';
    }

    public function moduleCode(): string
    {
        return 'inf';
    }

    public function previousBlocks(): array
    {
        return ['inf', 'alumnado', 'familias'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return count(array_filter(AcademicPlan::groups($context->profile(), $context->studentCount), fn (array $g): bool => $g['level'] === 'INF03'));
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $group = $this->groups($context)->orderBy('groups.code')->get(['groups.id'])->values()[$batch];
        $tutor = $this->of($context, 'group_tutors')->where('group_id', $group->id)->orderBy('user_id')->value('user_id')
            ?? throw new RuntimeException('Seed adaptation plan: infant group without tutor.');
        $teacher = User::query()->findOrFail($tutor);
        $days = $this->days($context);
        $zone = $this->settings->timezone();
        $counts = ['infant_adaptation_plans' => 0, 'infant_adaptation_plan_days' => 0];
        $at = static fn (string $date): CarbonImmutable => CarbonImmutable::parse("{$date} 17:00:00", $zone)->utc();

        // Quien ocupa plaza el primer y el último día del plan.
        $onDay = fn (string $date): array => $this->roster->occupyingEnrollmentsOfGroup((int) $group->id, CarbonImmutable::parse($date, $zone), true);
        $last = array_map(static fn (RosterEntry $e): int => $e->enrollmentId, $onDay($days[count($days) - 1]));
        $entries = array_values(array_filter($onDay($days[0]), static fn (RosterEntry $e): bool => in_array($e->enrollmentId, $last, true)));
        usort($entries, static fn (RosterEntry $a, RosterEntry $b): int => $a->enrollmentId <=> $b->enrollmentId);
        $entries = array_slice($entries, 0, self::PLANS_PER_GROUP);

        foreach ($entries as $position => $entry) {
            $plan = FrozenClock::at($at($days[0]), fn (): array => $this->plans->create([
                'enrollment' => $entry->publicId,
                'notes' => self::pick($random, AcademicCatalog::ADAPTATION_NOTES),
                'days' => array_map(static fn (string $date, int $i): array => [
                    'date' => $date,
                    'planned_entry' => '09:00',
                    'planned_exit' => AcademicCatalog::ADAPTATION_EXITS[$i],
                ], $days, array_keys($days)),
            ], $teacher, $this->permissions->decide($teacher, 'adaptacion_infantil.crear')));
            $counts['infant_adaptation_plans']++;
            $counts['infant_adaptation_plan_days'] += count($days);

            // El último del grupo se queda en borrador y sin evolución.
            if ($position === count($entries) - 1) {
                continue;
            }

            FrozenClock::at($at($days[0]), fn (): array => $this->plans->publish($plan['public_id'], $teacher, $this->permissions->decide($teacher, 'adaptacion_infantil.publicar')));

            foreach ($plan['days'] as $day) {
                FrozenClock::at($at($day['plan_date']), fn (): array => $this->plans->recordEvolution(
                    $day['public_id'],
                    ['evolution' => self::pick($random, AcademicCatalog::ADAPTATION_EVOLUTIONS)],
                    $teacher,
                    $this->permissions->decide($teacher, 'adaptacion_infantil.actualizar'),
                ));
            }
        }

        return $counts;
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $documents = DB::table('people')->where('tenant_id', $context->tenantId)->pluck('document_number', 'id')->all();
        $groups = DB::table('groups')->where('tenant_id', $context->tenantId)->pluck('code', 'id')->all();
        $plans = [];

        foreach ($this->of($context, 'infant_adaptation_plans')->get(['id', 'group_id', 'student_person_id', 'status', 'notes']) as $plan) {
            $plans[$plan->id] = [
                'group' => $groups[$plan->group_id], 'student' => $documents[$plan->student_person_id], 'status' => $plan->status, 'notes' => $plan->notes,
            ];
        }

        $days = $this->of($context, 'infant_adaptation_plan_days')->get(['plan_id', 'plan_date', 'planned_entry', 'planned_exit', 'evolution'])
            ->map(function (object $day) use ($plans): array {
                $data = (array) $day;
                unset($data['plan_id']);

                return ['student' => $plans[$day->plan_id]['student']] + $data;
            })->sortBy([['student', 'asc'], ['plan_date', 'asc']])->values()->all();

        return ['plans' => collect($plans)->values()->sortBy('student')->values()->all(), 'days' => $days];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $days = $this->days($context);
        $plans = $this->of($context, 'infant_adaptation_plans')->get(['id', 'group_id', 'status']);
        $planDays = $this->of($context, 'infant_adaptation_plan_days')->get(['plan_id', 'plan_date', 'evolution']);

        foreach ($this->groups($context)->pluck('groups.id') as $groupId) {
            $ofGroup = $plans->where('group_id', $groupId);

            if (! $ofGroup->contains('status', 'publicado') || ! $ofGroup->contains('status', 'borrador')) {
                $found[] = 'adaptacion_infantil.group_without_plans';
            }
        }

        if ($planDays->contains(fn (object $day): bool => ! in_array($day->plan_date, $days, true))) {
            $found[] = 'adaptacion_infantil.date_outside_plan';
        }

        $drafts = $plans->where('status', 'borrador')->pluck('id')->all();

        if ($planDays->contains(fn (object $day): bool => in_array($day->plan_id, $drafts, true) !== ($day->evolution === null))) {
            $found[] = 'adaptacion_infantil.evolution_mismatch';
        }

        return $found;
    }

    /**
     * @return list<string> primeros días lectivos (de lunes a viernes) del primer trimestre
     */
    private function days(BlockContext $context): array
    {
        $term = $this->of($context, 'academic_periods')->orderBy('starts_on')->orderBy('id')->first(['starts_on', 'ends_on']);
        $days = [];

        for ($day = CarbonImmutable::parse($term->starts_on); count($days) < self::DAYS && $day->toDateString() <= $term->ends_on; $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    private function groups(BlockContext $context): Builder
    {
        return $this->of($context, 'groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
            ->whereIn('c.code', array_keys(AcademicCatalog::INFANT_BANDS));
    }

    /**
     * @param  list<string>  $values
     */
    private static function pick(Randomizer $random, array $values): string
    {
        return $values[$random->getInt(0, count($values) - 1)];
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
