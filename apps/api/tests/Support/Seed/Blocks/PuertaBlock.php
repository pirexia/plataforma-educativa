<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Prl\Application\StudentMovementService;
use App\Modules\Prl\Domain\Models\StudentMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\FamilyPlan;
use Tests\Support\Seed\FrozenClock;
use Tests\Support\Seed\SyntheticDocuments;

/**
 * REQ-SEED bloque `puerta` (`funcional.md §6.3`, `§16.3`, `OPEN-SEED-13`): salidas del primer trimestre de los alumnos con
 * un autorizado de recogida de `familias`, una por semana, por `StudentMovementService` (`RN-SEED-14`) con conserjería como
 * actor y el reloj en el instante de cada salida (el servicio fija `occurred_at = now()` y la tabla es de solo anexar).
 *
 * **Quién recoge es un tutor con vínculo activo**, verificado por documento. El tercero autorizado no puede figurar en la
 * lista: exige fotografía (`RN-FAM-UNIT-84`) y el generador no escribe ninguna (`OPEN-SEED-12`), así que la puerta lo
 * rechazaría.
 */
final class PuertaBlock implements DatedSeedBlock
{
    private const STUDENTS_PER_BATCH = 20;

    private const WEEKS = 15;

    public function __construct(
        private readonly StudentMovementService $movements,
        private readonly TenantSettingsReader $settings,
    ) {}

    public function code(): string
    {
        return 'puerta';
    }

    public function moduleCode(): string
    {
        return 'prl';
    }

    public function previousBlocks(): array
    {
        return ['familias'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return (int) ceil(count($this->students($context)) / self::STUDENTS_PER_BATCH);
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $porter = User::query()->where('email', PersonalBlock::email('conserjeria_pas', 1, $context->profileKey))->firstOrFail();
        $zone = $this->settings->timezone();
        $weeks = $this->weeks($context);
        $count = 0;

        foreach (array_slice($this->students($context), $batch * self::STUDENTS_PER_BATCH, self::STUDENTS_PER_BATCH) as $index) {
            $student = DB::table('people')->where('tenant_id', $context->tenantId)
                ->where('document_number', SyntheticDocuments::passport('S', $index + 1))->first(['id', 'public_id']);
            $tutors = $this->activeTutors($context, (int) $student->id);
            $enrollments = $this->enrollmentsOf($context, (int) $student->id);

            foreach ($weeks as $days) {
                // El azar se consume igual esté o no matriculado ese día.
                $day = $days[$random->getInt(0, count($days) - 1)];
                $tutor = $tutors[$random->getInt(0, count($tutors) - 1)];
                $minute = $random->getInt(0, 20);

                if (! self::enrolledOn($enrollments, $day)) {
                    continue;
                }

                FrozenClock::at(CarbonImmutable::parse("{$day} 14:30:00", $zone)->addMinutes($minute)->utc(), fn () => $this->movements->record([
                    'student_person' => $student->public_id,
                    'direction' => StudentMovement::DIRECTION_EXIT,
                    'picked_up_by' => $tutor,
                    'verification_method' => StudentMovement::VERIFICATION_DOCUMENT,
                    'delivered_by' => null,
                    'off_schedule' => false,
                    'off_schedule_reason' => null,
                    'notes' => null,
                    'corrects' => null,
                    'correction_reason' => null,
                ], $porter, null));
                $count++;
            }
        }

        return ['student_movements' => $count];
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $documents = DB::table('people')->where('tenant_id', $context->tenantId)->pluck('document_number', 'id')->all();
        $emails = DB::table('users')->where('tenant_id', $context->tenantId)->pluck('email', 'id')->all();

        return ['movements' => $this->rows($context)->map(fn (object $row): array => [
            'occurred_at' => CarbonImmutable::parse($row->occurred_at)->utc()->toIso8601String(),
            'student' => $documents[$row->student_person_id],
            'picked_up_by' => $documents[$row->picked_up_by_person_id],
            'delivered_by' => $emails[$row->delivered_by],
            'direction' => $row->direction,
            'basis' => $row->basis,
            'verification_method' => $row->verification_method,
            'off_schedule' => $row->off_schedule,
        ])->sortBy([['occurred_at', 'asc'], ['student', 'asc']])->values()->all()];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $zone = $this->settings->timezone();
        $days = array_merge(...$this->weeks($context));
        $rows = $this->rows($context);

        if ($rows->isEmpty()) {
            return ['puerta.no_movements'];
        }

        if ($rows->contains(fn (object $r): bool => ! in_array(CarbonImmutable::parse($r->occurred_at)->setTimezone($zone)->toDateString(), $days, true))) {
            $found[] = 'puerta.date_outside_first_term';
        }

        if ($rows->contains(fn (object $r): bool => $r->direction !== StudentMovement::DIRECTION_EXIT || $r->basis !== 'tutor')) {
            $found[] = 'puerta.not_a_tutor_exit';
        }

        // Solo salen alumnos con autorizado de recogida.
        $authorized = DB::table('pickup_authorizations')->where('tenant_id', $context->tenantId)->pluck('student_person_id')->all();

        if ($rows->pluck('student_person_id')->diff($authorized)->isNotEmpty()) {
            $found[] = 'puerta.student_without_authorization';
        }

        return $found;
    }

    /**
     * Posición en `StudentPlan` de los alumnos con autorizado de recogida (el mismo plan que `familias`).
     *
     * @return list<int>
     */
    private function students(BlockContext $context): array
    {
        $units = array_filter(
            FamilyPlan::units($context->profile(), $context->studentCount, $context->seed),
            fn (array $unit): bool => $unit['pickup'],
        );

        return array_values(array_map(fn (array $unit): int => $unit['students'][0], $units));
    }

    /**
     * Días lectivos (de lunes a viernes) de las primeras `WEEKS` semanas del primer trimestre.
     *
     * @return list<list<string>>
     */
    private function weeks(BlockContext $context): array
    {
        $term = DB::table('academic_periods')->where('tenant_id', $context->tenantId)->whereNull('deleted_at')
            ->orderBy('starts_on')->orderBy('id')->first(['starts_on', 'ends_on']);
        $weeks = [];

        for ($day = CarbonImmutable::parse($term->starts_on); $day->toDateString() <= $term->ends_on; $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $weeks[$day->format('o-W')][] = $day->toDateString();
            }
        }

        return array_slice(array_values($weeks), 0, self::WEEKS);
    }

    /**
     * @return list<string> `public_id` de la persona de cada tutor con vínculo activo, por documento
     */
    private function activeTutors(BlockContext $context, int $studentPersonId): array
    {
        return DB::table('guardian_student_links as l')
            ->join('guardians as g', 'g.id', '=', 'l.guardian_id')
            ->join('people as p', 'p.id', '=', 'g.person_id')
            ->where('l.tenant_id', $context->tenantId)->where('l.student_person_id', $studentPersonId)
            ->where('l.status', 'activo')->whereNull('l.deleted_at')
            ->orderBy('p.document_number')->pluck('p.public_id')->all();
    }

    /**
     * @return list<object>
     */
    private function enrollmentsOf(BlockContext $context, int $studentPersonId): array
    {
        return DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.tenant_id', $context->tenantId)->where('s.person_id', $studentPersonId)->whereNull('e.deleted_at')
            ->get(['e.enrolled_on', 'e.withdrawn_on'])->all();
    }

    /**
     * @param  list<object>  $enrollments
     */
    private static function enrolledOn(array $enrollments, string $day): bool
    {
        foreach ($enrollments as $enrollment) {
            if ($enrollment->enrolled_on <= $day && ($enrollment->withdrawn_on === null || $enrollment->withdrawn_on > $day)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<int, object>
     */
    private function rows(BlockContext $context): Collection
    {
        return DB::table('student_movements')->where('tenant_id', $context->tenantId)->orderBy('id')->get();
    }
}
