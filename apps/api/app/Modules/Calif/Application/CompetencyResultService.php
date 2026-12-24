<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyResult;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §6.3 (1.16-c2, `RN-CALIF-90` a `-99`): lectura y escritura de las valoraciones por
 * competencia. Fichero sancionado de `AR-10` (recurso `evaluacion_competencias`).
 *
 * Bloqueos del `PUT` (`RN-CALIF-93`): curso y grupo `FOR SHARE` → evaluación `FOR SHARE` → aviso por evaluación, con
 * espacio de clave propio → catálogo `FOR SHARE` → escala → matrículas `FOR SHARE`. No frena a quien pone notas.
 */
final class CompetencyResultService
{
    public const MAX_ITEMS = 1000;

    public const MAX_CELLS = 2000;

    private const RESOURCE = 'evaluacion_competencias';

    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly CalifScopeService $scope,
        private readonly GradingScaleDirectory $scales,
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly TeachingMembership $membership,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly GroupDirectory $groups,
        private readonly TenantContext $tenant,
        private readonly ScopedQuery $scopedQuery,
        private readonly AuditRecorder $audit,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * Matrículas × competencias de una evaluación de grupo. La familia solo llega a las de sus alumnos y con la
     * evaluación cerrada y publicada (`RN-CALIF-95`); fuera de eso, `404`.
     *
     * @return array{evaluation: GroupEvaluation, writable: bool, scale: GradingScaleSummary, competencies: list<Competency>, rows: list<array{entry: RosterEntry, active: bool, name: string, results: array<int, CompetencyResult>}>}
     */
    public function grid(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->row($publicId, $actor);
        $groupId = (int) $evaluation->group_id;
        $whole = $decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->scope->groupIdsOf($actor), true));
        $family = ! $whole && $decision->hasScope(Scope::UnidadFamiliar) && $evaluation->status === 'cerrada' && $evaluation->published_at !== null
            ? array_fill_keys($this->scope->familyEnrollmentIdsOf($actor), true)
            : [];

        if (! $whole && $family === []) {
            throw ApiException::notFound();
        }

        $roster = [];

        foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $this->today()) as $entry) {
            $roster[$entry->enrollmentId] = $entry;
        }

        $results = $this->scopedQuery->constrain(CompetencyResult::query(), self::RESOURCE, $decision, $actor)
            ->where('group_evaluation_id', $evaluation->id)
            ->get();

        // `RN-CALIF-99`: quien ya no está activo en el grupo conserva y muestra sus valoraciones aquí.
        $gone = $results->pluck('enrollment_id')->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => isset($roster[$id]))->values()->all();
        $entries = $roster + ($gone === [] ? [] : $this->roster->entriesByIds($gone));

        if (! $whole) {
            $entries = array_intersect_key($entries, $family);

            if ($entries === []) {
                throw ApiException::notFound();
            }
        }

        [, $scale] = $this->configured($evaluation) ?? throw CalifErrors::conflict('calif.conflict.competencies_not_configured');
        $competencies = $this->competenciesOf($evaluation);

        if (count($entries) * $competencies->count() > self::MAX_CELLS) {
            throw CalifErrors::invalid('results', 'calif.validation.view_too_large');
        }

        $byEnrollment = [];

        foreach ($results as $result) {
            $byEnrollment[(int) $result->enrollment_id][(int) $result->competency_id] = $result;
        }

        $names = $this->people->refsByIds(array_values(array_map(static fn (RosterEntry $e): int => $e->studentPersonId, $entries)));
        $rows = [];

        foreach ($entries as $enrollmentId => $entry) {
            $rows[] = [
                'entry' => $entry,
                'active' => isset($roster[$enrollmentId]),
                'name' => $names[$entry->studentPersonId]->displayName ?? '',
                'results' => $byEnrollment[$enrollmentId] ?? [],
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['entry']->enrollmentId] <=> [mb_strtolower($b['name']), $b['entry']->enrollmentId]);

        // `RN-CALIF-98`: una fila `read` por consulta, antes de responder y sin valores.
        $this->audit->recordRead('group_evaluation', (int) $evaluation->id, (string) $evaluation->public_id, [
            'purpose' => $whole ? GradeService::PURPOSE_STAFF : GradeService::PURPOSE_FAMILY,
            'entries' => count($rows) * $competencies->count(),
        ]);

        return [
            'evaluation' => $evaluation,
            'writable' => $this->writes($evaluation, $actor, $this->permissions->decide($actor, self::RESOURCE.'.actualizar')),
            'scale' => $scale,
            'competencies' => array_values($competencies->all()),
            'rows' => $rows,
        ];
    }

    /** La evaluación de la ruta del `PUT`, con `RN-CALIF-94` comprobada **antes** de leer el cuerpo. */
    public function writable(string $publicId, User $actor, PermissionDecision $decision): GroupEvaluation
    {
        $evaluation = $this->evaluations->row($publicId, $actor);

        if (! $this->writes($evaluation, $actor, $decision)) {
            throw ApiException::notFound();
        }

        return $evaluation;
    }

    /**
     * `RN-CALIF-92`: conjunto, todo o nada, idempotente. `scale_value: null` borra; lo no enviado no se toca.
     *
     * @param  list<mixed>  $items
     * @return array{evaluation: GroupEvaluation, scale: GradingScaleSummary, results: list<array{enrollment: RosterEntry, competency: Competency, value: int|null}>}
     */
    public function write(GroupEvaluation $found, array $items, User $actor, PermissionDecision $decision): array
    {
        return DB::transaction(function () use ($found, $items, $actor, $decision): array {
            $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $this->groups->lockAliveForShare((int) $found->group_id) ?? throw ApiException::notFound();
            $evaluation = $this->evaluations->lockForGrading((int) $found->id);

            if ($evaluation->status !== 'abierta') {
                throw CalifErrors::conflict('calif.conflict.evaluation_closed');
            }

            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["calif-competencies:{$this->tenant->tenantId()}:{$evaluation->id}"]);

            [, $scale] = $this->configured($evaluation, lock: true) ?? throw CalifErrors::conflict('calif.conflict.competencies_not_configured');

            $this->roster->lockForShare(array_values(array_filter(
                array_map(static fn (mixed $item): mixed => is_array($item) ? ($item['enrollment'] ?? null) : null, $items),
                'is_string',
            )));

            $plan = $this->validated($items, $evaluation, $scale);

            $existing = $this->scopedQuery->constrain(CompetencyResult::query(), self::RESOURCE, $decision, $actor)
                ->where('group_evaluation_id', $evaluation->id)
                ->whereIn('enrollment_id', array_map(static fn (array $p): int => $p['enrollment']->enrollmentId, $plan))
                ->get()
                ->keyBy(static fn (CompetencyResult $r): string => "{$r->enrollment_id}:{$r->competency_id}");

            foreach ($plan as $item) {
                /** @var CompetencyResult|null $result */
                $result = $existing->get("{$item['enrollment']->enrollmentId}:{$item['competency']->id}");

                if ($item['value'] === null) {
                    $result?->delete();
                } elseif ($result === null) {
                    CompetencyResult::create([
                        'academic_year_id' => $evaluation->academic_year_id,
                        'group_evaluation_id' => $evaluation->id,
                        'enrollment_id' => $item['enrollment']->enrollmentId,
                        'competency_id' => $item['competency']->id,
                        'grading_scale_id' => $scale->id,
                        'scale_value_id' => $item['value'],
                    ]);
                } elseif ((int) $result->scale_value_id !== $item['value']) {
                    $result->fill(['scale_value_id' => $item['value'], 'grading_scale_id' => $scale->id])->save();
                }
            }

            return ['evaluation' => $evaluation, 'scale' => $scale, 'results' => $plan];
        });
    }

    /**
     * `C2` (`interfaz-competencias-1.16.md §2.2`): en cuáles de esas evaluaciones, ya visibles para el actor, hay rejilla
     * que enseñarle **como personal**: etapa con catálogo y escala, o valoraciones ya puestas.
     *
     * @param  list<GroupEvaluation>  $evaluations
     * @return array<int, bool> por id interno de evaluación
     */
    public function available(array $evaluations, User $actor): array
    {
        $read = $this->permissions->decide($actor, self::RESOURCE.'.leer');
        $available = array_fill_keys(array_map(static fn (GroupEvaluation $e): int => (int) $e->id, $evaluations), false);

        if (! $read->permitted || $evaluations === []) {
            return $available;
        }

        $reachedGroups = $read->isUnrestricted() ? null : ($read->hasScope(Scope::Grupo) ? $this->scope->groupIdsOf($actor) : []);
        // Mismo número de consultas con una fila que con muchas (`CA-CALIF-104`).
        $evaluated = CompetencyResult::query()->whereIn('group_evaluation_id', array_keys($available))->distinct()->pluck('group_evaluation_id')->map(fn ($id): int => (int) $id)->all();
        $configuredLevels = CompetencyCatalog::query()->whereNotNull('grading_scale_id')->pluck('education_level_id')->map(fn ($id): int => (int) $id)->all();
        $levels = $this->evaluations->educationLevelsOfPeriods(array_values(array_unique(array_map(static fn (GroupEvaluation $e): int => (int) $e->evaluation_period_id, $evaluations))));

        foreach ($evaluations as $evaluation) {
            $id = (int) $evaluation->id;
            $available[$id] = ($reachedGroups === null || in_array((int) $evaluation->group_id, $reachedGroups, true))
                && (in_array($id, $evaluated, true) || in_array($levels[(int) $evaluation->evaluation_period_id] ?? 0, $configuredLevels, true));
        }

        return $available;
    }

    /**
     * `RN-CALIF-96`: valoraciones que faltan al cerrar. Solo cuentan si la etapa tiene catálogo con escala y la
     * evaluación es `final` o ya tiene alguna. Recuento del grupo entero, sin ámbito de actor y sin devolver filas.
     */
    public function pendingCount(GroupEvaluation $evaluation): int
    {
        if ($this->configured($evaluation) === null) {
            return 0;
        }

        $started = CompetencyResult::query()->where('group_evaluation_id', $evaluation->id)->exists();
        $period = $this->evaluations->periodsById([(int) $evaluation->evaluation_period_id])[(int) $evaluation->evaluation_period_id] ?? null;

        if (! $started && ($period['kind'] ?? null) !== 'final') {
            return 0;
        }

        $enrollmentIds = array_map(static fn (RosterEntry $e): int => $e->enrollmentId, $this->roster->activeEnrollmentsOfGroup((int) $evaluation->group_id, $this->today()));
        $competencyIds = $this->liveCompetencies($evaluation)->modelKeys();
        $done = CompetencyResult::query()
            ->where('group_evaluation_id', $evaluation->id)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('competency_id', $competencyIds)
            ->count();

        return count($enrollmentIds) * count($competencyIds) - $done;
    }

    /**
     * `RN-CALIF-95` [DERIVADA]: evaluaciones **publicadas** con valoraciones de esas matrículas a las que llega el actor,
     * para el historial académico.
     *
     * @param  list<int>  $enrollmentIds
     * @return list<array{academic_year_id: int, enrollment_id: int, group_evaluation_id: int}>
     */
    public function publishedEvaluationsOf(array $enrollmentIds, User $actor): array
    {
        $read = $this->permissions->decide($actor, self::RESOURCE.'.leer');

        if (! $read->permitted || $enrollmentIds === []) {
            return [];
        }

        return array_values($this->scopedQuery->constrain(CompetencyResult::query(), self::RESOURCE, $read, $actor)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('group_evaluation_id', $this->scope->publishedEvaluationIds())
            ->get(['academic_year_id', 'enrollment_id', 'group_evaluation_id'])
            ->unique(static fn (CompetencyResult $r): string => "{$r->enrollment_id}:{$r->group_evaluation_id}")
            ->map(static fn (CompetencyResult $r): array => [
                'academic_year_id' => (int) $r->academic_year_id,
                'enrollment_id' => (int) $r->enrollment_id,
                'group_evaluation_id' => (int) $r->group_evaluation_id,
            ])->all());
    }

    /** `RN-CALIF-94`: `todos`, o `grupo` sobre un grupo **tutorizado** (dar clase en él no basta). */
    private function writes(GroupEvaluation $evaluation, User $actor, PermissionDecision $decision): bool
    {
        return $decision->permitted && ($decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo) && in_array(
            (int) $evaluation->group_id,
            $this->membership->tutoredGroupIdsFor((int) $actor->id, (int) $evaluation->academic_year_id),
            true,
        )));
    }

    /** @return array{CompetencyCatalog, GradingScaleSummary}|null `null` sin catálogo o sin escala */
    private function configured(GroupEvaluation $evaluation, bool $lock = false): ?array
    {
        $query = CompetencyCatalog::query()->where('education_level_id', $this->evaluations->educationLevelOf($evaluation));
        $catalog = $lock ? $query->sharedLock()->first() : $query->first();

        if ($catalog === null || $catalog->grading_scale_id === null) {
            return null;
        }

        $scaleId = (int) $catalog->grading_scale_id;
        $scale = $lock ? $this->scales->lockAliveForShare($scaleId) : ($this->scales->findManyById([$scaleId])[$scaleId] ?? null);

        return $scale === null ? null : [$catalog, $scale];
    }

    /** @return Collection<int, Competency> */
    private function liveCompetencies(GroupEvaluation $evaluation): Collection
    {
        return Competency::query()
            ->whereIn('competency_catalog_id', CompetencyCatalog::query()->where('education_level_id', $this->evaluations->educationLevelOf($evaluation))->select('id'))
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * `RN-CALIF-97`: una evaluación cerrada muestra solo las competencias con alguna valoración en ella.
     *
     * @return Collection<int, Competency>
     */
    private function competenciesOf(GroupEvaluation $evaluation): Collection
    {
        $competencies = $this->liveCompetencies($evaluation)->load('descriptors');

        if ($evaluation->status !== 'cerrada') {
            return $competencies;
        }

        $used = CompetencyResult::query()->where('group_evaluation_id', $evaluation->id)->distinct()->pluck('competency_id')->map(fn ($id): int => (int) $id)->all();

        return $competencies->filter(static fn (Competency $c): bool => in_array((int) $c->id, $used, true))->values();
    }

    /**
     * `RN-CALIF-90` (`INV-010`): los errores de todos los elementos en `results.<n>.<campo>`.
     *
     * @param  list<mixed>  $items
     * @return list<array{enrollment: RosterEntry, competency: Competency, value: int|null}>
     */
    private function validated(array $items, GroupEvaluation $evaluation, GradingScaleSummary $scale): array
    {
        $roster = [];

        foreach ($this->roster->activeEnrollmentsOfGroup((int) $evaluation->group_id, $this->today()) as $entry) {
            $roster[$entry->publicId] = $entry;
        }

        $competencies = $this->liveCompetencies($evaluation)->keyBy('public_id');
        $values = [];

        foreach ($scale->values as $value) {
            $values[$value->publicId] = $value->id;
        }

        $errors = new ValidationErrorBag;
        $seen = [];
        $plan = [];
        $add = static function (string $field, string $code) use ($errors): void {
            $errors->add($field, $code, $code);
        };

        foreach ($items as $n => $item) {
            $item = is_array($item) ? $item : [];

            // Issue #978: una clave mal escrita no puede pasar por omisión (y menos aquí, donde `null` borra).
            foreach (array_diff(array_keys($item), ['enrollment', 'competency', 'scale_value']) as $unknown) {
                $add("results.{$n}.{$unknown}", 'calif.validation.unknown_field');
            }

            $enrollment = is_string($item['enrollment'] ?? null) ? ($roster[$item['enrollment']] ?? null) : null;
            $competency = is_string($item['competency'] ?? null) ? $competencies->get($item['competency']) : null;
            $value = null;

            if ($enrollment === null) {
                $add("results.{$n}.enrollment", 'calif.validation.enrollment_not_in_group');
            }

            if ($competency === null) {
                $add("results.{$n}.competency", 'calif.validation.competency_not_in_catalog');
            }

            if (! array_key_exists('scale_value', $item)) {
                $add("results.{$n}.scale_value", 'calif.validation.required');
            } elseif ($item['scale_value'] !== null) {
                $value = is_string($item['scale_value']) ? ($values[$item['scale_value']] ?? null) : null;

                if ($value === null) {
                    $add("results.{$n}.scale_value", 'calif.validation.value_not_in_scale');
                }
            }

            if ($enrollment !== null && $competency !== null) {
                $cell = "{$enrollment->enrollmentId}:{$competency->id}";

                if (isset($seen[$cell])) {
                    $add("results.{$n}.competency", 'calif.validation.duplicate_result');
                }

                $seen[$cell] = true;
                $plan[] = ['enrollment' => $enrollment, 'competency' => $competency, 'value' => $value];
            }
        }

        $errors->throwIfAny();

        return $plan;
    }

    /** Fecha civil del centro (`EnrollmentRoster`). */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->timezone())->startOfDay();
    }
}
