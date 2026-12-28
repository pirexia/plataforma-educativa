<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Application\DailyLogService;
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
 * REQ-SEED bloque `agenda_infantil` (`REQ-INF/funcional.md §13.3.5`, 1.18-b, `REQ-INF-003`): parte diario de cada grupo 0-3
 * en tres días lectivos del primer trimestre, por los servicios de `inf` (`RN-SEED-14`) y con la tutora del grupo como actora,
 * con los cinco tipos de anotación. Los dos primeros días quedan publicados y el tercero en borrador. Textos de catálogo
 * ficticio, sin nada sanitario (`RN-INF-23`). Solo corre donde `inf` está contratado.
 */
final class AgendaInfantilBlock implements DatedSeedBlock
{
    private const DAYS = 3;

    /** Días lectivos que se dejan pasar desde el inicio del trimestre: las altas iniciales ya han empezado. */
    private const DAYS_SKIPPED = 20;

    private const PUBLISHED_DAYS = 2;

    public function __construct(
        private readonly DailyLogService $logs,
        private readonly PermissionResolver $permissions,
        private readonly EnrollmentRoster $roster,
        private readonly TenantSettingsReader $settings,
    ) {}

    public function code(): string
    {
        return 'agenda_infantil';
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
        $group = $this->groups($context)->orderBy('groups.code')->get(['groups.id', 'groups.public_id'])->values()[$batch];
        $tutor = $this->of($context, 'group_tutors')->where('group_id', $group->id)->orderBy('user_id')->value('user_id')
            ?? throw new RuntimeException('Seed daily log: infant group without tutor.');
        $teacher = User::query()->findOrFail($tutor);
        $create = $this->permissions->decide($teacher, 'agenda_infantil.crear');
        $publish = $this->permissions->decide($teacher, 'agenda_infantil.publicar');
        $zone = $this->settings->timezone();
        $counts = ['infant_daily_logs' => 0, 'infant_daily_log_entries' => 0];

        foreach ($this->days($context) as $number => $date) {
            FrozenClock::at(CarbonImmutable::parse("{$date} 17:00:00", $zone)->utc(), function () use ($group, $teacher, $create, $publish, $random, $date, $number, $zone, &$counts): void {
                $entries = $this->roster->occupyingEnrollmentsOfGroup((int) $group->id, CarbonImmutable::parse($date, $zone), true);
                usort($entries, static fn (RosterEntry $a, RosterEntry $b): int => $a->enrollmentId <=> $b->enrollmentId);

                foreach ($entries as $position => $entry) {
                    $this->logs->create([
                        'enrollment' => $entry->publicId, 'date' => $date,
                        'mood' => self::pick($random, AcademicCatalog::DAILY_MOODS),
                        'day_notes' => $position === 0 ? self::pick($random, AcademicCatalog::DAILY_NOTES) : null,
                    ], $teacher, $create);
                    $counts['infant_daily_logs']++;
                }

                $common = [
                    ['kind' => 'comida', 'meal_service' => 'comida', 'meal_amount' => self::pick($random, ['poco', 'mitad', 'casi_todo', 'todo']), 'occurred_at' => '12:30'],
                    ['kind' => 'descanso', 'sleep_minutes' => $random->getInt(30, 100), 'sleep_quality' => self::pick($random, ['bueno', 'regular']), 'occurred_at' => '14:00'],
                    ['kind' => 'higiene', 'hygiene_kind' => 'panal', 'occurred_at' => '15:15'],
                ];
                $done = $this->logs->bulk(['group' => $group->public_id, 'date' => $date, 'entries' => $common, 'excluded' => []], $teacher, $create);
                $counts['infant_daily_log_entries'] += $done['affected'] * count($common);

                foreach ([
                    ['kind' => 'hito', 'detail' => self::pick($random, AcademicCatalog::DAILY_MILESTONES)],
                    ['kind' => 'reposicion', 'supply_item' => self::pick($random, ['panales', 'ropa_cambio'])],
                ] as $fields) {
                    $this->logs->addEntry(['enrollment' => $entries[$number % count($entries)]->publicId, 'date' => $date, 'client_ref' => null, 'fields' => $fields], $teacher, $create);
                    $counts['infant_daily_log_entries']++;
                }

                if ($number < self::PUBLISHED_DAYS) {
                    $this->logs->publishGroup($group->public_id, $date, $teacher, $publish);
                }
            });
        }

        return $counts;
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $documents = DB::table('people')->where('tenant_id', $context->tenantId)->pluck('document_number', 'id')->all();
        $groups = DB::table('groups')->where('tenant_id', $context->tenantId)->pluck('code', 'id')->all();
        $logs = [];

        foreach ($this->of($context, 'infant_daily_logs')->get(['id', 'group_id', 'student_person_id', 'log_date', 'status', 'mood', 'day_notes']) as $log) {
            $logs[$log->id] = [
                'group' => $groups[$log->group_id], 'date' => $log->log_date, 'student' => $documents[$log->student_person_id],
                'status' => $log->status, 'mood' => $log->mood, 'day_notes' => $log->day_notes,
            ];
        }

        $entries = $this->of($context, 'infant_daily_log_entries')
            ->get(['daily_log_id', 'kind', 'occurred_at', 'meal_service', 'meal_amount', 'sleep_minutes', 'sleep_quality', 'hygiene_kind', 'supply_item', 'detail'])
            ->map(function (object $entry) use ($logs): array {
                $data = (array) $entry;
                unset($data['daily_log_id']);
                $log = $logs[$entry->daily_log_id];

                return ['date' => $log['date'], 'student' => $log['student']] + $data;
            })->sortBy([['date', 'asc'], ['student', 'asc'], ['kind', 'asc']])->values()->all();

        return [
            'logs' => collect($logs)->values()->sortBy([['date', 'asc'], ['student', 'asc']])->values()->all(),
            'entries' => $entries,
        ];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $days = $this->days($context);
        $logs = $this->of($context, 'infant_daily_logs')->get(['group_id', 'log_date', 'status']);

        foreach ($this->groups($context)->pluck('groups.id') as $groupId) {
            if ($logs->where('group_id', $groupId)->pluck('log_date')->unique()->count() !== count($days)) {
                $found[] = 'agenda_infantil.group_without_logs';
            }
        }

        if ($logs->contains(fn (object $log): bool => ! in_array($log->log_date, $days, true))) {
            $found[] = 'agenda_infantil.date_outside_plan';
        }

        foreach (['publicado', 'borrador'] as $status) {
            if (! $logs->contains('status', $status)) {
                $found[] = "agenda_infantil.no_{$status}";
            }
        }

        if ($this->of($context, 'infant_daily_log_entries')->distinct()->count('kind') !== 5) {
            $found[] = 'agenda_infantil.kind_missing';
        }

        return $found;
    }

    /**
     * @return list<string> días lectivos (de lunes a viernes) del primer trimestre
     */
    private function days(BlockContext $context): array
    {
        $term = $this->of($context, 'academic_periods')->orderBy('starts_on')->orderBy('id')->first(['starts_on', 'ends_on']);
        $days = [];

        for ($day = CarbonImmutable::parse($term->starts_on); $day->toDateString() <= $term->ends_on; $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $days[] = $day->toDateString();
            }
        }

        return array_slice($days, self::DAYS_SKIPPED, self::DAYS);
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
