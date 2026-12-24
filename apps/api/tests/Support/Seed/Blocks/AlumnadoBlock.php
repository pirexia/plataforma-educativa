<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\AcademicPlan;
use Tests\Support\Seed\SeedCatalog;
use Tests\Support\Seed\StudentPlan;
use Tests\Support\Seed\SyntheticDocuments;

/**
 * REQ-SEED bloque `alumnado` (`funcional.md §6.3`): alumnos y matrículas del curso de referencia, con repetidores, altas y
 * bajas a mitad de curso, por `StudentService` y `EnrollmentService` (`RN-SEED-14`) con el administrador del centro como
 * actor. Sin teléfonos, direcciones ni correos. Las fechas son relativas al curso, nunca al reloj (`RN-SEED-22`). Depende
 * de `inf` para que su veto de ratio actúe (donde `inf` no está contratado, queda omitido).
 */
final class AlumnadoBlock implements SeedBlock
{
    private const STUDENTS_PER_BATCH = 100;

    private const LOCALES = ['es-ES', 'en', 'de', 'fr'];

    public function __construct(
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollments,
    ) {}

    public function code(): string
    {
        return 'alumnado';
    }

    public function moduleCode(): string
    {
        return 'alum';
    }

    public function previousBlocks(): array
    {
        return ['estructura', 'inf'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return (int) ceil($context->studentCount / self::STUDENTS_PER_BATCH);
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $actor = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();
        $start = (int) $context->referenceYear;
        $year = (string) DB::table('academic_years')->where('tenant_id', $context->tenantId)->where('code', $start.'-'.($start + 1))->value('public_id');
        $courses = $this->of($context, 'courses')->pluck('public_id', 'code')->all();
        $groups = $this->of($context, 'groups')->pluck('public_id', 'code')->all();
        $plan = StudentPlan::students($context->profile(), $context->studentCount, $context->seed);
        $counts = ['students' => 0, 'enrollments' => 0, 'withdrawals' => 0, 'late_enrollments' => 0, 'repeaters' => 0];

        foreach (array_slice($plan, $batch * self::STUDENTS_PER_BATCH, self::STUDENTS_PER_BATCH, true) as $index => $planned) {
            $age = AcademicCatalog::age($planned['course']) + (int) $planned['repeater'];
            [$givenName, $familyName] = SeedCatalog::personName($random);

            $student = $this->students->create([
                'given_name' => $givenName,
                'family_name_1' => $familyName,
                'family_name_2' => SeedCatalog::familyName($random),
                // Con 0 años, nacido antes de que empiece el curso.
                'birth_date' => sprintf('%04d-%02d-%02d', $start - $age, $random->getInt(1, $age === 0 ? 8 : 12), $random->getInt(1, 28)),
                'document_type' => 'pasaporte',
                'document_number' => SyntheticDocuments::passport('S', $index + 1),
                'locale' => self::LOCALES[$index] ?? SeedCatalog::locale($random),
            ], null);

            $enrollment = $this->enrollments->create($actor, [
                'student' => $student->public_id,
                'academic_year' => $year,
                'course' => $courses[$planned['course']],
                'group' => $groups[$planned['group']],
                'enrolled_on' => $planned['enrolled'] === null ? "{$start}-09-01" : ($start + $planned['enrolled'][0]).'-'.$planned['enrolled'][1],
            ]);

            if ($planned['withdrawn'] !== null) {
                [$offset, $day, $reason] = $planned['withdrawn'];
                $this->enrollments->withdraw($actor, $enrollment->public_id, ['withdrawn_on' => ($start + $offset).'-'.$day, 'withdrawal_reason' => $reason]);
                $counts['withdrawals']++;
            }

            $counts['students']++;
            $counts['enrollments']++;
            $counts['late_enrollments'] += (int) ($planned['enrolled'] !== null);
            $counts['repeaters'] += (int) $planned['repeater'];
        }

        return $counts;
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        return ['enrollments' => $this->enrollmentRows($context)->orderBy('p.document_number')
            ->get(['p.document_type', 'p.document_number', 'p.given_name', 'p.family_name_1', 'p.family_name_2', 'p.birth_date', 'p.locale',
                'c.code as course', 'g.code as group', 'e.status', 'e.enrolled_on', 'e.withdrawn_on', 'e.withdrawal_reason'])
            ->map(fn (object $row): array => (array) $row)->all()];
    }

    public function verify(BlockContext $context): array
    {
        $start = (int) $context->referenceYear;
        $plan = StudentPlan::students($context->profile(), $context->studentCount, $context->seed);
        $rows = $this->enrollmentRows($context)->get(['p.document_number', 'p.birth_date', 'p.locale', 'c.code as course', 'g.id as group_id', 'g.code as group', 'e.status', 'e.enrolled_on']);
        $found = [];

        if ($rows->count() !== $context->studentCount || $rows->unique('document_number')->count() !== $context->studentCount) {
            $found[] = 'alumnado.count';
        }

        $sizes = array_column(AcademicPlan::groups($context->profile(), $context->studentCount), 'size', 'code');

        if ($rows->countBy('group')->all() != $sizes) {
            $found[] = 'alumnado.group_sizes';
        }

        // `CA-SEED-019`: la edad es la del curso, salvo en los repetidores del plan, que tienen exactamente un año más.
        $byDocument = [];

        foreach ($plan as $index => $planned) {
            $byDocument[SyntheticDocuments::passport('S', $index + 1)] = $planned;
        }

        $wrongAge = $rows->filter(fn (object $r): bool => ! isset($byDocument[$r->document_number])
            || $start - (int) substr($r->birth_date, 0, 4) !== AcademicCatalog::age($r->course) + (int) $byDocument[$r->document_number]['repeater']);

        if ($wrongAge->isNotEmpty()) {
            $found[] = 'alumnado.age';
        }

        if ($rows->where('status', 'baja')->count() !== count(array_filter($plan, fn (array $s): bool => $s['withdrawn'] !== null)) || $rows->where('status', 'baja')->isEmpty()) {
            $found[] = 'alumnado.withdrawals';
        }

        if ($rows->where('enrolled_on', '>', "{$start}-09-01")->count() !== count(array_filter($plan, fn (array $s): bool => $s['enrolled'] !== null))) {
            $found[] = 'alumnado.late_enrollments';
        }

        if (array_diff(self::LOCALES, $rows->pluck('locale')->all()) !== []) {
            $found[] = 'alumnado.locale_missing';
        }

        if (isset(AcademicCatalog::levels($context->profile())['INF03'])) {
            $maxima = $this->of($context, 'infant_groups')
                ->join('infant_ratio_rules as r', function ($join): void {
                    $join->on('r.age_band', '=', 'infant_groups.age_band')->on('r.academic_year_id', '=', 'infant_groups.academic_year_id')
                        ->on('r.tenant_id', '=', 'infant_groups.tenant_id')->whereNull('r.deleted_at');
                })
                ->pluck('r.max_students_per_group', 'infant_groups.group_id');
            $active = $rows->where('status', 'activa')->countBy('group_id');

            if ($maxima->filter(fn (int $max, int $groupId): bool => ($active[$groupId] ?? 0) === $max)->isEmpty()) {
                $found[] = 'alumnado.no_full_infant_group';
            }
        }

        return $found;
    }

    private function enrollmentRows(BlockContext $context): Builder
    {
        return DB::table('enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('people as p', 'p.id', '=', 's.person_id')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->join('groups as g', 'g.id', '=', 'e.group_id')
            ->where('e.tenant_id', $context->tenantId)
            ->whereNull('e.deleted_at');
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
