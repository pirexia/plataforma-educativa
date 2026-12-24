<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Application\AttendanceScopeService;
use App\Modules\Asistencia\Application\AttendanceSettingsService;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\PermissionResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use RuntimeException;
use Tests\Support\Seed\AcademicPlan;

/**
 * REQ-SEED bloque `asistencia` (`funcional.md §16.3`, `CA-SEED-050`): pases del primer trimestre del curso de referencia,
 * con faltas, retrasos, parte justificadas, umbral y alertas, por los servicios de `asistencia` (`RN-SEED-14`).
 *
 * Cada grupo pasa lista `DAYS_PER_GROUP` días (uno por semana, rotando el día): los de ESO, Bachillerato y 4.º a 6.º de
 * Primaria, por sesión (las dos primeras de ese día, con su docente como actor, ámbito `clase`); el resto, un pase diario
 * del administrador del centro (ámbito `todos`: el pase diario no se alcanza por `clase` y el generador no crea tutores de
 * grupo). Un grupo usa siempre el mismo modo. No hay calendario de festivos en `acad` ni en `curso`: son lectivos los días
 * de lunes a viernes del período «primer trimestre». El lote 0 fija el umbral; los siguientes, `GROUPS_PER_BATCH` grupos.
 */
final class AsistenciaBlock implements DatedSeedBlock
{
    private const GROUPS_PER_BATCH = 4;

    private const DAYS_PER_GROUP = 15;

    private const SESSIONS_PER_DAY = 2;

    public const THRESHOLD = 3;

    /** Cursos de Primaria que pasan lista por sesión (con ESO y Bachillerato enteros). */
    private const SESSION_COURSES = ['P4', 'P5', 'P6'];

    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly EnrollmentRoster $roster,
    ) {}

    public function code(): string
    {
        return 'asistencia';
    }

    public function moduleCode(): string
    {
        return 'asistencia';
    }

    public function previousBlocks(): array
    {
        return ['alumnado'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return 1 + (int) ceil(count(AcademicPlan::groups($context->profile(), $context->studentCount)) / self::GROUPS_PER_BATCH);
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        // En modo síncrono los tres centros comparten proceso, y este servicio memoriza los cursos con pases sin distinguir
        // centro (el trabajador de cola ya lo olvida entre trabajos).
        app()->forgetInstance(AttendanceScopeService::class);

        if ($batch === 0) {
            app(AttendanceSettingsService::class)->put(self::THRESHOLD);

            return ['attendance_settings' => 1];
        }

        $admin = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();
        $rolls = app(AttendanceRollService::class);
        $counts = ['attendance_rolls' => 0, 'attendance_marks' => 0, 'justified_marks' => 0, 'attendance_alerts' => 0];
        $days = $this->days($context);
        $groups = $this->of($context, 'groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
            ->join('education_levels as l', 'l.id', '=', 'c.education_level_id')
            ->orderBy('groups.code')->get(['groups.id', 'groups.public_id', 'c.code as course', 'l.code as level'])
            ->slice(($batch - 1) * self::GROUPS_PER_BATCH, self::GROUPS_PER_BATCH);
        /** @var array<int, array{user: User, decision: PermissionDecision}> $teachers */
        $teachers = [];
        $adminActor = ['user' => $admin, 'decision' => $this->permissions->decide($admin, 'asistencia.crear')];
        $approve = $this->permissions->decide($admin, 'asistencia.aprobar');

        foreach ($groups as $group) {
            $bySession = self::bySession($group->level, $group->course);
            $absentee = null;
            /** @var list<array{enrollment: string, date: string}> $absences */
            $absences = [];

            foreach ($days as $number => $day) {
                $date = $day->toDateString();
                $entries = $this->roster->activeEnrollmentsOfGroup((int) $group->id, $day);

                if ($entries === []) {
                    continue;
                }

                // Un alumno por grupo falta a menudo: así siempre hay alertas.
                $absentee ??= $entries[$random->getInt(0, count($entries) - 1)]->publicId;
                $sessions = $bySession ? $this->sessionsOf($context, (int) $group->id, $day->dayOfWeekIso) : [null];

                foreach ($sessions as $session) {
                    $actor = $adminActor;

                    if ($session !== null) {
                        $id = (int) $session->user_id;
                        $teachers[$id] ??= $this->actor($id);
                        $actor = $teachers[$id];
                    }

                    $marks = $this->marks($entries, $absentee, $number, $random);
                    $rolls->create($actor['user'], $actor['decision'], [
                        'group' => $group->public_id,
                        'date' => $date,
                        'timetable_session' => $session?->public_id,
                        'recorded_at' => null,
                        'marks' => $marks,
                    ]);
                    $counts['attendance_rolls']++;
                    $counts['attendance_marks'] += count($marks);

                    foreach ($marks as $mark) {
                        if ($mark['type'] === 'falta' && $mark['enrollment'] !== $absentee) {
                            $absences[$mark['enrollment'].' '.$date] = ['enrollment' => $mark['enrollment'], 'date' => $date];
                        }
                    }
                }
            }

            // Una de cada dos ausencias (salvo las del alumno que falta a menudo) queda justificada, con sus marcas del día.
            foreach (array_values($absences) as $index => $absence) {
                if ($index % 2 === 0) {
                    $counts['justified_marks'] += $rolls->justify($admin, $approve, [
                        'enrollment' => $absence['enrollment'], 'from' => $absence['date'], 'to' => $absence['date'],
                    ]);
                }
            }

            $counts['attendance_alerts'] += $this->of($context, 'attendance_alerts')->where('group_id', $group->id)->count();
        }

        return $counts;
    }

    public function afterBatch(BlockContext $context): void {}

    /**
     * Las tablas se leen por separado y se cruzan en PHP: recién escritas en la transacción del lote no tienen
     * estadísticas, y una sola consulta con todos los cruces (y la RLS) dio un plan de bucles anidados que no terminaba.
     */
    public function export(BlockContext $context): array
    {
        $pluck = fn (string $table, string $column): array => DB::table($table)->where('tenant_id', $context->tenantId)->pluck($column, 'id')->all();
        $groups = $pluck('groups', 'code');
        $subjects = $pluck('subjects', 'code');
        $emails = $pluck('users', 'email');
        $slots = $pluck('time_slots', 'starts_at');
        $sessionSlots = $pluck('timetable_sessions', 'time_slot_id');
        $students = $pluck('students', 'person_id');
        $enrollments = $pluck('enrollments', 'student_id');
        $documents = $pluck('people', 'document_number');
        $document = fn (int $enrollmentId): string => $documents[$students[$enrollments[$enrollmentId]]];

        $rolls = [];

        foreach ($this->rollRows($context)->get(['r.id', 'r.group_id', 'r.roll_date', 'r.timetable_session_id', 'r.subject_id', 'r.taken_by', 'r.roster_size']) as $roll) {
            $rolls[$roll->id] = [
                'group' => $groups[$roll->group_id],
                'roll_date' => $roll->roll_date,
                'starts_at' => $roll->timetable_session_id === null ? '' : $slots[$sessionSlots[$roll->timetable_session_id]],
                'subject' => $roll->subject_id === null ? null : $subjects[$roll->subject_id],
                'email' => $emails[$roll->taken_by],
                'roster_size' => $roll->roster_size,
            ];
        }

        $marks = [];

        foreach ($this->of($context, 'attendance_marks')->get(['roll_id', 'enrollment_id', 'mark_type', 'justified_at']) as $mark) {
            $marks[] = [
                'group' => $rolls[$mark->roll_id]['group'],
                'roll_date' => $rolls[$mark->roll_id]['roll_date'],
                'starts_at' => $rolls[$mark->roll_id]['starts_at'],
                'document_number' => $document((int) $mark->enrollment_id),
                'mark_type' => $mark->mark_type,
                'justified' => $mark->justified_at !== null,
            ];
        }

        $alerts = $this->of($context, 'attendance_alerts')->get(['enrollment_id', 'absence_count', 'threshold', 'status'])
            ->map(fn (object $alert): array => [
                'document_number' => $document((int) $alert->enrollment_id),
                'absence_count' => $alert->absence_count, 'threshold' => $alert->threshold, 'status' => $alert->status,
            ])->all();

        return [
            'settings' => $this->of($context, 'attendance_settings')->pluck('unjustified_absence_threshold')->all(),
            'rolls' => collect($rolls)->values()->sortBy([['group', 'asc'], ['roll_date', 'asc'], ['starts_at', 'asc']])->values()->all(),
            'marks' => collect($marks)->sortBy([['group', 'asc'], ['roll_date', 'asc'], ['starts_at', 'asc'], ['document_number', 'asc']])->values()->all(),
            'alerts' => collect($alerts)->sortBy([['document_number', 'asc'], ['absence_count', 'asc']])->values()->all(),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $days = array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $this->days($context));
        [$from, $to] = $this->firstTerm($context);
        $rolls = $this->rollRows($context)->get(['r.group_id', 'r.roll_date', 'r.timetable_session_id']);

        if ((int) $this->of($context, 'attendance_settings')->value('unjustified_absence_threshold') !== self::THRESHOLD) {
            $found[] = 'asistencia.threshold';
        }

        if ($rolls->contains(fn (object $r): bool => $r->roll_date < $from || $r->roll_date > $to || CarbonImmutable::parse($r->roll_date)->isWeekend())) {
            $found[] = 'asistencia.date_outside_first_term';
        }

        // Un grupo pasa lista en todos sus días previstos.
        $perGroup = $rolls->groupBy('group_id');

        if ($perGroup->count() !== $this->of($context, 'groups')->count()
            || $perGroup->contains(fn ($own): bool => $own->pluck('roll_date')->unique()->count() !== count($days))) {
            $found[] = 'asistencia.group_without_rolls';
        }

        if ($rolls->groupBy(fn (object $r): string => "{$r->group_id}|{$r->roll_date}")
            ->contains(fn ($own): bool => $own->map(fn (object $r): bool => $r->timetable_session_id === null)->unique()->count() > 1)) {
            $found[] = 'asistencia.mixed_modes';
        }

        if ($rolls->contains(fn (object $r): bool => $r->timetable_session_id === null) === false
            || $rolls->contains(fn (object $r): bool => $r->timetable_session_id !== null) === false) {
            $found[] = 'asistencia.mode_missing';
        }

        foreach (['falta', 'retraso'] as $type) {
            if (! $this->markRows($context)->where('m.mark_type', $type)->exists()) {
                $found[] = "asistencia.no_{$type}";
            }
        }

        if (! $this->markRows($context)->whereNotNull('m.justified_at')->exists()) {
            $found[] = 'asistencia.no_justified';
        }

        if (! $this->of($context, 'attendance_alerts')->exists()) {
            $found[] = 'asistencia.no_alert';
        }

        return $found;
    }

    public static function bySession(string $level, string $course): bool
    {
        return in_array($level, ['ESO', 'BAC'], true) || in_array($course, self::SESSION_COURSES, true);
    }

    /**
     * @return array{user: User, decision: PermissionDecision}
     */
    private function actor(int $userId): array
    {
        $user = User::query()->findOrFail($userId);

        return ['user' => $user, 'decision' => $this->permissions->decide($user, 'asistencia.crear')];
    }

    /**
     * @param  list<RosterEntry>  $entries
     * @return list<array{enrollment: string, type: string}>
     */
    private function marks(array $entries, string $absentee, int $day, Randomizer $random): array
    {
        $marks = [];

        foreach ($entries as $entry) {
            $draw = $random->getInt(1, 100);
            $type = match (true) {
                $entry->publicId === $absentee && $day % 3 === 0 => 'falta',
                $draw <= 3 => 'falta',
                $draw <= 6 => 'retraso',
                default => null,
            };

            if ($type !== null) {
                $marks[] = ['enrollment' => $entry->publicId, 'type' => $type];
            }
        }

        return $marks;
    }

    /**
     * Las primeras sesiones del grupo ese día de la semana, con su docente.
     *
     * @return list<object>
     */
    private function sessionsOf(BlockContext $context, int $groupId, int $weekday): array
    {
        $sessions = $this->of($context, 'timetable_sessions')
            ->join('time_slots as ts', 'ts.id', '=', 'timetable_sessions.time_slot_id')
            ->join('teaching_assignments as ta', 'ta.id', '=', 'timetable_sessions.teaching_assignment_id')
            ->where('ta.group_id', $groupId)->where('ts.weekday', $weekday)
            ->orderBy('ts.starts_at')->limit(self::SESSIONS_PER_DAY)
            ->get(['timetable_sessions.public_id', 'ta.user_id'])->all();

        return $sessions === [] ? throw new RuntimeException('Seed attendance: group without sessions that weekday.') : $sessions;
    }

    /**
     * @return array{0: string, 1: string} primer y último día del primer trimestre (el mismo en todas las etapas)
     */
    private function firstTerm(BlockContext $context): array
    {
        $term = $this->of($context, 'academic_periods')->orderBy('starts_on')->orderBy('id')->first(['starts_on', 'ends_on']);

        return [(string) $term->starts_on, (string) $term->ends_on];
    }

    /**
     * Uno por semana, rotando el día: de lunes a viernes dentro del primer trimestre.
     *
     * @return list<CarbonImmutable>
     */
    private function days(BlockContext $context): array
    {
        [$from, $to] = $this->firstTerm($context);
        $weekdays = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $weekdays[] = $day;
            }
        }

        $days = [];

        for ($week = 0; $week < self::DAYS_PER_GROUP; $week++) {
            $index = $week * 5 + $week % 5;

            if ($index < count($weekdays)) {
                $days[] = $weekdays[$index];
            }
        }

        return $days;
    }

    private function rollRows(BlockContext $context): Builder
    {
        return DB::table('attendance_rolls as r')->where('r.tenant_id', $context->tenantId)->whereNull('r.deleted_at');
    }

    private function markRows(BlockContext $context): Builder
    {
        return DB::table('attendance_marks as m')->join('attendance_rolls as r', 'r.id', '=', 'm.roll_id')
            ->where('m.tenant_id', $context->tenantId)->whereNull('m.deleted_at')->whereNull('r.deleted_at');
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
