<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Application\EvaluationPeriodService;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Application\GradingScaleAssignmentService;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Application\GroupEvaluationTransitionService;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Support\Authorization\PermissionResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;
use Tests\Support\Seed\FrozenClock;

/**
 * REQ-SEED bloque `calif` (`funcional.md §16.3`, `CA-SEED-052`): los tres períodos de evaluación parciales de cada etapa,
 * su escala (cualitativa en Infantil y Primaria, numérica en ESO y Bachillerato), las evaluaciones de grupo de la primera y
 * sus notas, por los servicios de `calif` (`RN-SEED-14`). Configura, abre, cierra y publica el administrador del centro; cada
 * clase la califica su docente (ámbito `clase`). Cierre y publicación (`1.16-b`): el primer grupo por código queda
 * `abierta`, el segundo `cerrada` sin publicar y el resto publicados, para que la demo enseñe los tres estados.
 *
 * `calif` solo admite notas de las matrículas activas «hoy»: se califica con el reloj en el último día del primer trimestre,
 * así que la huella no depende de cuándo se genere. El lote 0 crea lo común; los siguientes, `GROUPS_PER_BATCH` grupos.
 */
final class CalifBlock implements SeedBlock
{
    private const GROUPS_PER_BATCH = 3;

    /** Etapas (`education_levels.stage`) que califican con la escala numérica. */
    private const NUMERIC_STAGES = ['eso', 'bachillerato'];

    /** Peso de cada valor de la escala cualitativa, en su orden (de Insuficiente a Sobresaliente). */
    private const QUALITATIVE_WEIGHTS = [8, 17, 25, 30, 20];

    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly EnrollmentRoster $roster,
    ) {}

    public function code(): string
    {
        return 'calif';
    }

    public function moduleCode(): string
    {
        return 'calif';
    }

    public function previousBlocks(): array
    {
        return ['estructura', 'alumnado'];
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
        // En modo síncrono los tres centros comparten proceso y este servicio memoriza grupos y cursos sin distinguir centro.
        app()->forgetInstance(CalifScopeService::class);
        $admin = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();

        return FrozenClock::at($this->gradingDay($context), fn (): array => $batch === 0
            ? $this->configure($context, $admin)
            : $this->grade($context, $batch - 1, $random, $admin));
    }

    public function afterBatch(BlockContext $context): void {}

    /** Las tablas se leen por separado y se cruzan en PHP (ver `AsistenciaBlock::export`). */
    public function export(BlockContext $context): array
    {
        $pluck = fn (string $table, string $column): array => DB::table($table)->where('tenant_id', $context->tenantId)->pluck($column, 'id')->all();
        $levels = $pluck('education_levels', 'code');
        $groups = $pluck('groups', 'code');
        $subjects = $pluck('subjects', 'code');
        $scales = $pluck('grading_scales', 'code');
        $scaleValues = $pluck('grading_scale_values', 'code');
        $students = $pluck('students', 'person_id');
        $enrollments = $pluck('enrollments', 'student_id');
        $documents = $pluck('people', 'document_number');

        $periods = [];

        foreach ($this->of($context, 'evaluation_periods')->get(['id', 'education_level_id', 'kind', 'position', 'name_translations']) as $period) {
            $periods[$period->id] = [
                'level' => $levels[$period->education_level_id], 'kind' => $period->kind, 'position' => (int) $period->position,
                'name' => $period->name_translations,
            ];
        }

        $evaluations = [];

        foreach ($this->of($context, 'group_evaluations')->get(['id', 'evaluation_period_id', 'group_id', 'status', 'published_at']) as $evaluation) {
            $evaluations[$evaluation->id] = [
                'group' => $groups[$evaluation->group_id], 'position' => $periods[$evaluation->evaluation_period_id]['position'],
                'status' => $evaluation->status, 'published' => $evaluation->published_at !== null,
            ];
        }

        $grades = [];

        foreach ($this->of($context, 'grades')->get(['group_evaluation_id', 'enrollment_id', 'subject_id', 'grading_scale_id', 'numeric_value', 'scale_value_id']) as $grade) {
            $grades[] = [
                'group' => $evaluations[$grade->group_evaluation_id]['group'],
                'subject' => $subjects[$grade->subject_id],
                'document_number' => $documents[$students[$enrollments[$grade->enrollment_id]]],
                'scale' => $scales[$grade->grading_scale_id],
                'value' => $grade->numeric_value,
                'scale_value' => $grade->scale_value_id === null ? null : $scaleValues[$grade->scale_value_id],
            ];
        }

        $assignments = $this->of($context, 'grading_scale_assignments')->get(['education_level_id', 'subject_id', 'grading_scale_id'])
            ->map(fn (object $row): array => [
                'level' => $levels[$row->education_level_id],
                'subject' => $row->subject_id === null ? null : $subjects[$row->subject_id],
                'scale' => $scales[$row->grading_scale_id],
            ])->all();

        return [
            'periods' => collect($periods)->values()->sortBy([['level', 'asc'], ['position', 'asc']])->values()->all(),
            'assignments' => collect($assignments)->sortBy([['level', 'asc'], ['subject', 'asc']])->values()->all(),
            'evaluations' => collect($evaluations)->values()->sortBy([['group', 'asc'], ['position', 'asc']])->values()->all(),
            'grades' => collect($grades)->sortBy([['group', 'asc'], ['subject', 'asc'], ['document_number', 'asc']])->values()->all(),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $levels = $this->of($context, 'education_levels')->count();
        $groupIds = $this->of($context, 'groups')->pluck('id');

        if ($this->of($context, 'evaluation_periods')->count() !== $levels * count(AcademicCatalog::EVALUATION_PERIODS)) {
            $found[] = 'calif.periods';
        }

        if ($this->of($context, 'grading_scale_assignments')->whereNull('subject_id')->distinct()->count('education_level_id') !== $levels) {
            $found[] = 'calif.scale_not_assigned';
        }

        $evaluations = $this->of($context, 'group_evaluations')->get(['group_id', 'status', 'published_at']);

        if ($evaluations->pluck('group_id')->unique()->count() !== $groupIds->count()
            || $evaluations->count() !== $groupIds->count()) {
            $found[] = 'calif.group_without_evaluation';
        }

        // Un grupo abierto, otro cerrado sin publicar y el resto publicados.
        $open = $evaluations->where('status', 'abierta')->count();
        $unpublished = $evaluations->where('status', 'cerrada')->whereNull('published_at')->count();
        $published = $evaluations->where('status', 'cerrada')->whereNotNull('published_at')->count();

        if ($open !== 1 || $unpublished !== 1 || $published !== $groupIds->count() - 2) {
            $found[] = 'calif.evaluation_states';
        }

        // Una nota por matrícula activa al final del primer trimestre y materia del grupo.
        $students = [];

        foreach ($groupIds as $groupId) {
            $students[$groupId] = count($this->roster->activeEnrollmentsOfGroup((int) $groupId, $this->gradingDay($context)));
        }

        $expected = $this->of($context, 'group_subjects')->pluck('group_id')->sum(fn (int $groupId): int => $students[$groupId] ?? 0);

        if ($expected === 0 || $this->of($context, 'grades')->count() !== $expected) {
            $found[] = 'calif.grades';
        }

        return $found;
    }

    /**
     * @return array<string, int>
     */
    private function configure(BlockContext $context, User $admin): array
    {
        $counts = ['evaluation_periods' => 0, 'grading_scale_assignments' => 0, 'group_evaluations' => 0];
        $periods = app(EvaluationPeriodService::class);
        $assignments = app(GradingScaleAssignmentService::class);
        $evaluations = app(GroupEvaluationService::class);
        $open = $this->permissions->decide($admin, 'evaluacion.crear');
        $scales = $this->of($context, 'grading_scales')->pluck('public_id', 'code')->all();

        foreach ($this->of($context, 'education_levels')->orderBy('code')->get(['id', 'public_id', 'stage']) as $level) {
            $assignments->create([
                'education_level' => $level->public_id, 'subject' => null,
                'grading_scale' => $scales[in_array($level->stage, self::NUMERIC_STAGES, true) ? 'NUM10' : 'CUAL'],
            ], $admin);
            $counts['grading_scale_assignments']++;

            $terms = $this->of($context, 'academic_periods')->where('education_level_id', $level->id)->orderBy('starts_on')->pluck('public_id');
            $first = null;

            foreach (AcademicCatalog::EVALUATION_PERIODS as $index => $name) {
                $period = $periods->create([
                    'education_level' => $level->public_id, 'kind' => 'parcial', 'academic_period' => $terms[$index],
                    'name_translations' => $name, 'position' => $index + 1,
                ], $admin);
                $first ??= $period->public_id;
                $counts['evaluation_periods']++;
            }

            $counts['group_evaluations'] += $evaluations->open($first, null, $admin, $open)['created'];
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function grade(BlockContext $context, int $chunk, Randomizer $random, User $admin): array
    {
        $service = app(GradeService::class);
        $day = $this->gradingDay($context);
        $scaleValues = $this->of($context, 'grading_scale_values')
            ->join('grading_scales as sc', 'sc.id', '=', 'grading_scale_values.grading_scale_id')
            ->where('sc.code', 'CUAL')->orderBy('grading_scale_values.position')->pluck('grading_scale_values.public_id')->all();
        $groups = $this->of($context, 'groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
            ->join('education_levels as l', 'l.id', '=', 'c.education_level_id')
            ->orderBy('groups.code')->get(['groups.id', 'l.stage'])
            ->slice($chunk * self::GROUPS_PER_BATCH, self::GROUPS_PER_BATCH);
        $teachers = [];
        $counts = ['grades' => 0, 'closed' => 0, 'published' => 0];
        $transitions = app(GroupEvaluationTransitionService::class);
        $ordinal = $chunk * self::GROUPS_PER_BATCH;

        foreach ($groups as $group) {
            $evaluation = (string) $this->of($context, 'group_evaluations')->where('group_id', $group->id)->value('public_id');
            $entries = $this->roster->activeEnrollmentsOfGroup((int) $group->id, $day);
            usort($entries, fn (RosterEntry $a, RosterEntry $b): int => $a->enrollmentId <=> $b->enrollmentId);
            $numeric = in_array($group->stage, self::NUMERIC_STAGES, true);
            $classes = $this->of($context, 'teaching_assignments')
                ->join('group_subjects as gs', 'gs.id', '=', 'teaching_assignments.group_subject_id')
                ->join('subjects as s', 's.id', '=', 'gs.subject_id')
                ->where('teaching_assignments.group_id', $group->id)
                ->orderBy('s.code')->get(['s.public_id as subject', 'teaching_assignments.user_id']);

            foreach ($classes as $class) {
                if ($entries === []) {
                    continue;
                }

                $id = (int) $class->user_id;
                $teachers[$id] ??= User::query()->findOrFail($id);
                $decision = $this->permissions->decide($teachers[$id], 'calificacion.actualizar');
                $items = array_map(fn (RosterEntry $entry): array => ['enrollment' => $entry->publicId] + ($numeric
                    ? ['value' => $this->numericValue($random)]
                    : ['scale_value' => $this->qualitativeValue($random, $scaleValues)]), $entries);
                $target = $service->writableClass($evaluation, $class->subject, $teachers[$id], $decision);
                $counts['grades'] += count($service->write($target, $items, $teachers[$id], $decision)['grades']);
            }

            if ($ordinal > 0) {
                $found = $transitions->close(GroupEvaluation::query()->where('public_id', $evaluation)->firstOrFail(), false, $admin);
                $counts['closed']++;

                if ($ordinal > 1) {
                    $transitions->publish($found, $admin);
                    $counts['published']++;
                }
            }

            $ordinal++;
        }

        return $counts;
    }

    /** De cuarto en cuarto de punto; una de cada ocho, suspensa. */
    private function numericValue(Randomizer $random): string
    {
        $quarters = $random->getInt(1, 8) === 1 ? $random->getInt(8, 19) : $random->getInt(20, 40);

        return number_format($quarters / 4, 2, '.', '');
    }

    /**
     * @param  list<string>  $values  `public_id` de los valores, en su orden
     */
    private function qualitativeValue(Randomizer $random, array $values): string
    {
        $draw = $random->getInt(1, array_sum(self::QUALITATIVE_WEIGHTS));

        foreach (self::QUALITATIVE_WEIGHTS as $index => $weight) {
            $draw -= $weight;

            if ($draw <= 0) {
                break;
            }
        }

        return $values[$index];
    }

    /** El último día del primer trimestre del curso de referencia, a mediodía. */
    private function gradingDay(BlockContext $context): CarbonImmutable
    {
        return CarbonImmutable::parse(AcademicCatalog::firstTermEndsOn((int) $context->referenceYear).' 12:00:00', 'Europe/Madrid');
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
