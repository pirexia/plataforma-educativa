<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\User;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Application\DevelopmentIndicatorService;
use App\Modules\Inf\Application\DevelopmentReportService;
use App\Modules\Inf\Application\InfantCycleLevelService;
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
 * REQ-SEED bloque `informes_infantil` (`REQ-INF/funcional.md §13.4.5`, 1.18-c, `REQ-INF-002`): escala e indicadores del
 * primer ciclo (lote 0) y, por grupo 0-3, un informe del primer período por alumno, por los servicios de `inf`
 * (`RN-SEED-14`), con la tutora del grupo y dirección como actoras: publicados, con uno pendiente de validar y uno en
 * borrador. La escala es la cualitativa `CUAL` de `estructura`: crear otra cambiaría su huella. Textos de catálogo
 * ficticio, sin nada sanitario. Bloque propio para no cambiar la huella de `inf` ni la de `agenda_infantil`.
 */
final class InformesInfantilBlock implements DatedSeedBlock
{
    public function __construct(
        private readonly InfantCycleLevelService $cycles,
        private readonly DevelopmentIndicatorService $indicators,
        private readonly DevelopmentReportService $reports,
        private readonly PermissionResolver $permissions,
        private readonly EnrollmentRoster $roster,
        private readonly TenantSettingsReader $settings,
    ) {}

    public function code(): string
    {
        return 'informes_infantil';
    }

    public function moduleCode(): string
    {
        return 'inf';
    }

    public function previousBlocks(): array
    {
        return ['estructura', 'inf', 'alumnado', 'familias'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return 1 + count(array_filter(AcademicPlan::groups($context->profile(), $context->studentCount), fn (array $g): bool => $g['level'] === 'INF03'));
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $director = User::query()->whereHas('roles', fn ($q) => $q->where('code', 'direccion'))->orderBy('id')->firstOrFail();

        return $batch === 0 ? $this->catalog($context, $director) : $this->group($context, $batch - 1, $director, $random);
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $documents = DB::table('people')->where('tenant_id', $context->tenantId)->pluck('document_number', 'id')->all();
        $indicators = $this->of($context, 'infant_development_indicators')->orderBy('age_band')->orderBy('area')->orderBy('position')
            ->get(['id', 'age_band', 'area', 'position', 'text_translations']);
        $keys = $indicators->mapWithKeys(fn (object $i): array => [$i->id => "{$i->age_band}/{$i->area}/{$i->position}"])->all();
        $values = DB::table('grading_scale_values')->where('tenant_id', $context->tenantId)->pluck('code', 'id')->all();
        $reports = $this->of($context, 'infant_development_reports')->get(['id', 'student_person_id', 'status', 'kind', 'version', 'global_comment']);
        $students = $reports->mapWithKeys(fn (object $r): array => [$r->id => $documents[$r->student_person_id]])->all();

        return [
            'indicators' => $indicators->map(fn (object $i): array => ['key' => $keys[$i->id], 'text' => $i->text_translations])->all(),
            'reports' => $reports->map(fn (object $r): array => [
                'student' => $students[$r->id], 'status' => $r->status, 'kind' => $r->kind, 'version' => $r->version, 'comment' => $r->global_comment,
            ])->sortBy('student')->values()->all(),
            'ratings' => $this->of($context, 'infant_development_report_ratings')->get(['report_id', 'indicator_id', 'scale_value_id'])
                ->map(fn (object $r): array => ['student' => $students[$r->report_id], 'indicator' => $keys[$r->indicator_id], 'value' => $values[$r->scale_value_id]])
                ->sortBy([['student', 'asc'], ['indicator', 'asc']])->values()->all(),
            'notes' => $this->of($context, 'infant_development_report_area_notes')->get(['report_id', 'area', 'observation'])
                ->map(fn (object $n): array => ['student' => $students[$n->report_id], 'area' => $n->area, 'observation' => $n->observation])
                ->sortBy([['student', 'asc'], ['area', 'asc']])->values()->all(),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $found = [];
        $reports = $this->of($context, 'infant_development_reports')->get(['id', 'group_id', 'status']);

        foreach ($this->groups($context)->pluck('groups.id') as $groupId) {
            if (! $reports->where('group_id', $groupId)->contains('status', 'publicado')) {
                $found[] = 'informes_infantil.group_without_published';
            }
        }

        if (! $reports->contains('status', 'borrador') || ! $reports->contains('status', 'pendiente_validacion')) {
            $found[] = 'informes_infantil.states_missing';
        }

        $rated = $this->of($context, 'infant_development_report_ratings')->distinct()->pluck('report_id')->all();

        if ($reports->contains(fn (object $report): bool => ! in_array($report->id, $rated, true))) {
            $found[] = 'informes_infantil.report_without_ratings';
        }

        return $found;
    }

    /** Escala del ciclo (`CUAL`) e indicadores de cada tramo y área. */
    private function catalog(BlockContext $context, User $director): array
    {
        $start = (int) $context->referenceYear;
        $year = (string) $this->of($context, 'academic_years')->where('code', $start.'-'.($start + 1))->value('public_id');
        $scale = (string) $this->of($context, 'grading_scales')->where('code', 'CUAL')->value('public_id');
        $cycle = (string) $this->of($context, 'infant_cycle_levels')->value('public_id');
        $this->cycles->update($cycle, ['development_scale' => $scale], $director);
        $decision = $this->permissions->decide($director, 'informe_desarrollo.actualizar');
        $count = 0;

        foreach (AcademicCatalog::INFANT_BANDS as $band) {
            foreach (AcademicCatalog::DEVELOPMENT_INDICATORS as $area => $texts) {
                foreach ($texts as $position => $text) {
                    $this->indicators->create([
                        'academic_year' => $year, 'area' => $area, 'age_band' => $band, 'position' => $position + 1, 'text' => ['es-ES' => $text],
                    ], $director, $decision);
                    $count++;
                }
            }
        }

        return ['infant_development_indicators' => $count];
    }

    private function group(BlockContext $context, int $index, User $director, Randomizer $random): array
    {
        $group = $this->groups($context)->orderBy('groups.code')->get(['groups.id', 'c.code as course'])->values()[$index];
        $tutor = $this->of($context, 'group_tutors')->where('group_id', $group->id)->orderBy('user_id')->value('user_id')
            ?? throw new RuntimeException('Seed development reports: infant group without tutor.');
        $teacher = User::query()->findOrFail($tutor);
        $term = $this->of($context, 'academic_periods')->join('education_levels as l', 'l.id', '=', 'academic_periods.education_level_id')
            ->where('l.code', 'INF03')->orderBy('starts_on')->first(['academic_periods.public_id', 'academic_periods.ends_on']);
        $zone = $this->settings->timezone();
        $at = CarbonImmutable::parse("{$term->ends_on} 17:00:00", $zone)->utc();
        $indicators = $this->of($context, 'infant_development_indicators')->where('age_band', AcademicCatalog::INFANT_BANDS[$group->course])
            ->orderBy('area')->orderBy('position')->pluck('public_id')->all();
        $values = DB::table('grading_scale_values')->join('grading_scales as sc', 'sc.id', '=', 'grading_scale_values.grading_scale_id')
            ->where('grading_scale_values.tenant_id', $context->tenantId)->where('sc.code', 'CUAL')->whereNull('grading_scale_values.deleted_at')
            ->orderBy('grading_scale_values.position')->pluck('grading_scale_values.public_id')->all();
        $entries = $this->roster->occupyingEnrollmentsOfGroup((int) $group->id, CarbonImmutable::parse($term->ends_on, $zone), true);
        usort($entries, static fn (RosterEntry $a, RosterEntry $b): int => $a->enrollmentId <=> $b->enrollmentId);
        $can = fn (User $user, string $action) => $this->permissions->decide($user, "informe_desarrollo.{$action}");
        $counts = ['infant_development_reports' => 0];

        FrozenClock::at($at, function () use ($entries, $term, $teacher, $director, $indicators, $values, $random, $can, &$counts): void {
            foreach ($entries as $position => $entry) {
                $report = $this->reports->create(['enrollment' => $entry->publicId, 'kind' => 'periodo', 'period' => (string) $term->public_id], $teacher, $can($teacher, 'crear'))['public_id'];
                $counts['infant_development_reports']++;
                $this->reports->update($report, [
                    'global_comment' => AcademicCatalog::DEVELOPMENT_COMMENT,
                    'ratings' => array_map(static fn (string $indicator): array => ['indicator' => $indicator, 'scale_value' => $values[$random->getInt(0, count($values) - 1)]], $indicators),
                    'area_notes' => array_map(static fn (string $area): array => [
                        'area' => $area, 'observation' => AcademicCatalog::DEVELOPMENT_NOTES[$random->getInt(0, count(AcademicCatalog::DEVELOPMENT_NOTES) - 1)],
                    ], array_keys(AcademicCatalog::DEVELOPMENT_INDICATORS)),
                ], $teacher, $can($teacher, 'actualizar'));

                // El último del grupo se queda en borrador y el penúltimo, pendiente de validar.
                $remaining = count($entries) - $position;

                if ($remaining === 1 && $position > 0) {
                    continue;
                }

                $this->reports->submit($report, $teacher, $can($teacher, 'actualizar'));

                if ($remaining === 2 && $position > 0) {
                    continue;
                }

                $this->reports->validate($report, $director, $can($director, 'aprobar'));
                $this->reports->publish($report, $director, $can($director, 'publicar'));
            }
        });

        return $counts;
    }

    private function groups(BlockContext $context): Builder
    {
        return $this->of($context, 'groups')->join('courses as c', 'c.id', '=', 'groups.course_id')
            ->whereIn('c.code', array_keys(AcademicCatalog::INFANT_BANDS));
    }

    private function of(BlockContext $context, string $table): Builder
    {
        return DB::table($table)->where("{$table}.tenant_id", $context->tenantId)->whereNull("{$table}.deleted_at");
    }
}
