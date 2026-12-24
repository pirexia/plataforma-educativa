<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Acad\Application\AcademicPeriodService;
use App\Modules\Acad\Application\CourseService;
use App\Modules\Acad\Application\EducationLevelService;
use App\Modules\Acad\Application\FacilityService;
use App\Modules\Acad\Application\GradingScaleService;
use App\Modules\Acad\Application\GroupService;
use App\Modules\Acad\Application\GroupSubjectsService;
use App\Modules\Acad\Application\GroupTutorsService;
use App\Modules\Acad\Application\SubjectService;
use App\Modules\Acad\Application\TeachingAssignmentService;
use App\Modules\Acad\Application\TimetableFrameService;
use App\Modules\Acad\Application\TimetableSessionService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;

/**
 * REQ-SEED bloque `estructura` (`funcional.md §6.3`, `§16.3`): etapas, cursos, materias, espacios, grupos, tutorías,
 * asignación docente, horarios, períodos lectivos y escalas, todo por los servicios de `acad` (`RN-SEED-14`) y con el
 * administrador del centro como actor. El lote 0 crea lo común; los siguientes, los grupos de `GROUPS_PER_BATCH` en
 * `GROUPS_PER_BATCH`. El plan (`AcademicPlan`) es determinista: cada lote lo recalcula.
 */
final class EstructuraBlock implements SeedBlock
{
    private const GROUPS_PER_BATCH = 6;

    public function __construct(
        private readonly EducationLevelService $levels,
        private readonly CourseService $courses,
        private readonly SubjectService $subjects,
        private readonly GroupService $groups,
        private readonly GroupSubjectsService $groupSubjects,
        private readonly GroupTutorsService $tutors,
        private readonly TeachingAssignmentService $assignments,
        private readonly TimetableFrameService $frames,
        private readonly TimetableSessionService $sessions,
        private readonly FacilityService $facilities,
        private readonly AcademicPeriodService $periods,
        private readonly GradingScaleService $scales,
    ) {}

    public function code(): string
    {
        return 'estructura';
    }

    public function moduleCode(): string
    {
        return 'acad';
    }

    public function previousBlocks(): array
    {
        return ['curso', 'personal'];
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
        $actor = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();

        return $batch === 0 ? $this->generateCommon($context, $actor) : $this->generateGroups($context, $batch - 1, $actor);
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $rows = fn (Builder $query): array => $query->get()->map(fn (object $row): array => (array) $row)->all();
        $of = fn (string $table): Builder => DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
        $email = fn (Builder $query): Builder => $query->join('users', 'users.id', '=', $query->from.'.user_id');

        return [
            'levels' => $rows($of('education_levels')->orderBy('code')->select(['code', 'stage', 'regime', 'name_translations', 'position'])),
            'courses' => $rows($of('courses')->join('education_levels as l', 'l.id', '=', 'courses.education_level_id')
                ->orderBy('courses.code')->select(['courses.code', 'l.code as level', 'courses.name_translations'])),
            'subjects' => $rows($of('subjects')->join('courses as c', 'c.id', '=', 'subjects.course_id')
                ->orderBy('c.code')->orderBy('subjects.code')->select(['c.code as course', 'subjects.code', 'subjects.name_translations'])),
            'groups' => $rows($of('groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
                ->orderBy('groups.code')->select(['c.code as course', 'groups.code', 'groups.name'])),
            'group_subjects' => $rows($of('group_subjects')->join('groups as g', 'g.id', '=', 'group_subjects.group_id')
                ->join('subjects as s', 's.id', '=', 'group_subjects.subject_id')
                ->orderBy('g.code')->orderBy('s.code')->select(['g.code as group', 's.code as subject'])),
            'tutors' => $rows($email($of('group_tutors'))->join('groups as g', 'g.id', '=', 'group_tutors.group_id')
                ->orderBy('g.code')->orderBy('users.email')->select(['g.code as group', 'users.email'])),
            'assignments' => $rows($email($of('teaching_assignments'))->join('groups as g', 'g.id', '=', 'teaching_assignments.group_id')
                ->join('group_subjects as gs', 'gs.id', '=', 'teaching_assignments.group_subject_id')
                ->join('subjects as s', 's.id', '=', 'gs.subject_id')
                ->orderBy('g.code')->orderBy('s.code')->select(['g.code as group', 's.code as subject', 'users.email'])),
            'facilities' => $rows($of('facilities')->orderBy('code')->select(['facility_type', 'code', 'name'])),
            'slots' => $rows($of('time_slots')->join('timetable_frames as f', 'f.id', '=', 'time_slots.timetable_frame_id')
                ->join('education_levels as l', 'l.id', '=', 'f.education_level_id')
                ->orderBy('l.code')->orderBy('weekday')->orderBy('starts_at')
                ->select(['l.code as level', 'f.frame_type', 'f.name_translations', 'weekday', 'starts_at', 'ends_at'])),
            'sessions' => $rows($this->sessionRows($context)
                ->join('users', 'users.id', '=', 'ta.user_id')
                ->join('group_subjects as gs', 'gs.id', '=', 'ta.group_subject_id')
                ->join('subjects as s', 's.id', '=', 'gs.subject_id')
                ->leftJoin('facilities as r', 'r.id', '=', 'timetable_sessions.facility_id')
                ->orderBy('g.code')->orderBy('ts.weekday')->orderBy('ts.starts_at')
                ->select(['g.code as group', 'ts.weekday', 'ts.starts_at', 's.code as subject', 'users.email', 'r.code as facility'])),
            'periods' => $rows($of('academic_periods')->join('education_levels as l', 'l.id', '=', 'academic_periods.education_level_id')
                ->orderBy('l.code')->orderBy('starts_on')
                ->select(['l.code as level', 'period_type', 'academic_periods.name_translations', 'starts_on', 'ends_on'])),
            'scales' => $rows($of('grading_scales')->orderBy('code')
                ->select(['code', 'scale_type', 'name_translations', 'min_value', 'max_value', 'decimals', 'passing_min_value'])),
            'scale_values' => $rows($of('grading_scale_values')->join('grading_scales as sc', 'sc.id', '=', 'grading_scale_values.grading_scale_id')
                ->orderBy('sc.code')->orderBy('grading_scale_values.position')
                ->select(['sc.code as scale', 'grading_scale_values.code', 'label_translations', 'is_passing', 'range_min', 'range_max'])),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $of = fn (string $table): Builder => DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
        $profile = $context->profile();
        $levels = AcademicCatalog::levels($profile);
        $found = [];

        if ($of('education_levels')->pluck('regime', 'code')->all() != $levels) {
            $found[] = 'estructura.levels';
        }

        if ($of('groups')->count() !== count(AcademicPlan::groups($profile, $context->studentCount))) {
            $found[] = 'estructura.group_count';
        }

        if ($of('group_tutors')->distinct()->count('group_id') !== $of('groups')->count()) {
            $found[] = 'estructura.group_without_tutor';
        }

        if ($of('teaching_assignments')->distinct()->count('group_subject_id') !== $of('group_subjects')->count()) {
            $found[] = 'estructura.subject_without_teacher';
        }

        if ($of('teaching_assignments')->distinct()->count('user_id') !== PersonalBlock::staff($context->studentCount)['docente']) {
            $found[] = 'estructura.teacher_without_assignment';
        }

        if ($this->sessionRows($context)->distinct()->count('ta.group_id') !== $of('groups')->count()) {
            $found[] = 'estructura.group_without_timetable';
        }

        if ($of('academic_periods')->count() !== count($levels) * count(AcademicCatalog::PERIODS)) {
            $found[] = 'estructura.periods';
        }

        if ($of('grading_scales')->count() !== 2) {
            $found[] = 'estructura.scales';
        }

        return $found;
    }

    private function sessionRows(BlockContext $context): Builder
    {
        return DB::table('timetable_sessions')
            ->join('time_slots as ts', 'ts.id', '=', 'timetable_sessions.time_slot_id')
            ->join('teaching_assignments as ta', 'ta.id', '=', 'timetable_sessions.teaching_assignment_id')
            ->join('groups as g', 'g.id', '=', 'ta.group_id')
            ->where('timetable_sessions.tenant_id', $context->tenantId)
            ->whereNull('timetable_sessions.deleted_at');
    }

    /**
     * Etapas, cursos, materias, horario marco, períodos lectivos, escalas y espacios comunes.
     *
     * @return array<string, int>
     */
    private function generateCommon(BlockContext $context, User $actor): array
    {
        $profile = $context->profile();
        $start = (int) $context->referenceYear;
        $year = (string) DB::table('academic_years')->where('tenant_id', $context->tenantId)->where('code', $start.'-'.($start + 1))->value('public_id');
        $counts = ['education_levels' => 0, 'courses' => 0, 'subjects' => 0, 'timetable_frames' => 0, 'academic_periods' => 0, 'grading_scales' => 0, 'facilities' => 0];
        $slots = [];

        for ($weekday = 1; $weekday <= AcademicCatalog::WEEKDAYS; $weekday++) {
            foreach (AcademicCatalog::SLOTS as [$from, $to]) {
                $slots[] = ['weekday' => $weekday, 'starts_at' => $from, 'ends_at' => $to];
            }
        }

        foreach (AcademicCatalog::levels($profile) as $code => $regime) {
            $definition = AcademicCatalog::LEVELS[$code];
            $level = $this->levels->create([
                'academic_year' => $year, 'code' => $code, 'name_translations' => $definition['name'],
                'stage' => $definition['stage'], 'regime' => $regime, 'position' => ++$counts['education_levels'],
            ], $actor);

            foreach (AcademicCatalog::courses($code) as $definitionCourse) {
                $course = $this->courses->create([
                    'education_level' => $level->public_id, 'code' => $definitionCourse['code'],
                    'name_translations' => $definitionCourse['name'], 'position' => ++$counts['courses'],
                ], $actor);
                $position = 0;

                foreach (AcademicCatalog::subjects($code) as $subjectCode => $name) {
                    $this->subjects->create(['course' => $course->public_id, 'code' => $subjectCode, 'name_translations' => $name, 'position' => ++$position], $actor);
                    $counts['subjects']++;
                }
            }

            $this->frames->create([
                'education_level' => $level->public_id, 'frame_type' => 'ordinaria', 'slots' => $slots,
                'name_translations' => ['es-ES' => 'Horario ordinario', 'en' => 'Regular timetable', 'de' => 'Regulärer Stundenplan', 'fr' => 'Horaire habituel'],
            ], $actor);
            $counts['timetable_frames']++;

            foreach (AcademicCatalog::PERIODS as $index => $period) {
                $this->periods->create([
                    'education_level' => $level->public_id, 'period_type' => 'trimestre', 'name_translations' => $period['name'],
                    'starts_on' => ($start + $period['from'][0]).'-'.$period['from'][1], 'ends_on' => ($start + $period['to'][0]).'-'.$period['to'][1],
                    'position' => $index + 1,
                ], $actor);
                $counts['academic_periods']++;
            }
        }

        foreach ($this->scaleDefinitions() as $scale) {
            $this->scales->create($year, $scale['scale_type'], $scale, $actor);
            $counts['grading_scales']++;
        }

        foreach (AcademicCatalog::RESOURCES as [$code, $name]) {
            $this->facilities->create(['facility_type' => 'recurso', 'code' => $code, 'name' => $name]);
            $counts['facilities']++;
        }

        return $counts;
    }

    /**
     * Grupos con su aula, materias, docentes, tutor y horario.
     *
     * @return array<string, int>
     */
    private function generateGroups(BlockContext $context, int $chunk, User $actor): array
    {
        $teacherCount = PersonalBlock::staff($context->studentCount)['docente'];
        $teachers = [];

        for ($number = 1; $number <= $teacherCount; $number++) {
            $teachers[] = (string) DB::table('users')->where('tenant_id', $context->tenantId)
                ->where('email', PersonalBlock::email('docente', $number, $context->profileKey))->value('public_id');
        }

        $plan = AcademicPlan::teaching($context->profile(), $context->studentCount, $teacherCount, $context->seed);
        $of = fn (string $table): Builder => DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
        $courses = $of('courses')->pluck('public_id', 'code')->all();
        $counts = ['groups' => 0, 'facilities' => 0, 'group_subjects' => 0, 'group_tutors' => 0, 'teaching_assignments' => 0, 'timetable_sessions' => 0];

        foreach (array_slice($plan, $chunk * self::GROUPS_PER_BATCH, self::GROUPS_PER_BATCH, true) as $index => $entry) {
            $planned = $entry['group'];
            $courseName = collect(AcademicCatalog::courses($planned['level']))->firstWhere('code', $planned['course'])['name']['es-ES'];
            $group = $this->groups->create([
                'course' => $courses[$planned['course']], 'code' => $planned['code'], 'name' => $courseName.' '.$planned['letter'], 'position' => $index + 1,
            ], $actor);
            $room = $this->facilities->create(['facility_type' => 'aula', 'code' => 'A-'.$planned['code'], 'name' => 'Aula '.$planned['code']]);
            $subjects = $of('subjects')->join('courses as c', 'c.id', '=', 'subjects.course_id')->where('c.code', $planned['course'])
                ->pluck('subjects.public_id', 'subjects.code')->all();

            $this->groupSubjects->replace($group->public_id, array_values($subjects), $actor);
            $this->tutors->replace($group->public_id, [$teachers[$entry['tutor']]], $actor);

            $slots = $of('time_slots')->join('timetable_frames as f', 'f.id', '=', 'time_slots.timetable_frame_id')
                ->join('education_levels as l', 'l.id', '=', 'f.education_level_id')->where('l.code', $planned['level'])
                ->orderBy('weekday')->orderBy('starts_at')->get(['time_slots.public_id', 'weekday'])
                ->groupBy('weekday')->map->values();

            foreach ($entry['subjects'] as $subjectCode => $teaching) {
                $assignment = $this->assignments->create([
                    'teacher' => $teachers[$teaching['teacher']], 'group' => $group->public_id, 'subject' => $subjects[$subjectCode], 'subgroup' => null,
                ], $actor);

                foreach ($teaching['slots'] as $slot) {
                    // Las franjas se recorren primero por hora y luego por día: así la semana queda repartida.
                    $this->sessions->create([
                        'time_slot' => $slots[$slot % AcademicCatalog::WEEKDAYS + 1][intdiv($slot, AcademicCatalog::WEEKDAYS)]->public_id,
                        'teaching_assignment' => $assignment->public_id,
                        'facility' => $room->public_id,
                    ], $actor);
                    $counts['timetable_sessions']++;
                }

                $counts['teaching_assignments']++;
            }

            $counts['groups']++;
            $counts['facilities']++;
            $counts['group_tutors']++;
            $counts['group_subjects'] += count($subjects);
        }

        return $counts;
    }

    /**
     * Las dos escalas que necesitará `calif`: la cualitativa (Infantil y Primaria) y la numérica (ESO y Bachillerato).
     *
     * @return list<array<string, mixed>>
     */
    private function scaleDefinitions(): array
    {
        $value = fn (string $code, bool $passing, string $es, string $en, string $de, string $fr): array => [
            'code' => $code, 'is_passing' => $passing, 'label_translations' => ['es-ES' => $es, 'en' => $en, 'de' => $de, 'fr' => $fr],
        ];

        return [
            [
                'code' => 'CUAL', 'scale_type' => 'cualitativa',
                'name_translations' => ['es-ES' => 'De Insuficiente a Sobresaliente', 'en' => 'Fail to Outstanding', 'de' => 'Ungenügend bis Sehr gut', 'fr' => 'D’Insuffisant à Excellent'],
                'values' => [
                    $value('IN', false, 'Insuficiente', 'Fail', 'Ungenügend', 'Insuffisant'),
                    $value('SU', true, 'Suficiente', 'Pass', 'Ausreichend', 'Passable'),
                    $value('BI', true, 'Bien', 'Good', 'Befriedigend', 'Assez bien'),
                    $value('NT', true, 'Notable', 'Very good', 'Gut', 'Bien'),
                    $value('SB', true, 'Sobresaliente', 'Outstanding', 'Sehr gut', 'Excellent'),
                ],
            ],
            [
                'code' => 'NUM10', 'scale_type' => 'numerica', 'min_value' => '0', 'max_value' => '10', 'decimals' => 2, 'passing_min_value' => '5',
                'name_translations' => ['es-ES' => 'Numérica de 0 a 10', 'en' => 'Numeric, 0 to 10', 'de' => 'Numerisch von 0 bis 10', 'fr' => 'Numérique de 0 à 10'],
            ],
        ];
    }
}
