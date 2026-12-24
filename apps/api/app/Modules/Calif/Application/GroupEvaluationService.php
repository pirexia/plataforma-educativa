<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md §4.2, §5.3 (`RN-CALIF-20`, `-21`), 1.16-a: evaluaciones de grupo. Fichero sancionado de `AR-10`
 * (recurso `evaluacion`): lo que sirve a un actor pasa por `ScopedQuery`.
 *
 * La apertura bloquea, en este orden: curso (`FOR SHARE`) → período de evaluación (`FOR UPDATE`, que serializa dos
 * aperturas del mismo período y su borrado) → grupos por id (`FOR SHARE`, que cierra la carrera con su borrado en `acad`).
 */
final class GroupEvaluationService
{
    public function __construct(
        private readonly CalifYears $years,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly ScopedQuery $scopedQuery,
    ) {}

    /**
     * api.md §2, listado: solo las que alcanza el sujeto (`todos`, `grupo`).
     *
     * @param  array{evaluation_period: list<string>, group: list<string>, status: list<string>, published: ?bool, sort: string, per_page: int}  $filters
     * @return array{page: LengthAwarePaginator<int, GroupEvaluation>, periods: array<int, array{public_id: string, position: int, kind: string, name_translations: array<string, string>}>}
     */
    public function list(?string $academicYear, array $filters, User $actor, PermissionDecision $decision): array
    {
        $year = $this->years->forListing($academicYear, $actor);

        $query = $this->scopedQuery->constrain(GroupEvaluation::query(), 'evaluacion', $decision, $actor)
            ->where('academic_year_id', $year->id);

        if ($filters['evaluation_period'] !== []) {
            $query->whereIn('evaluation_period_id', EvaluationPeriod::query()->whereIn('public_id', $filters['evaluation_period'])->select('id'));
        }

        if ($filters['group'] !== []) {
            $query->whereIn('group_id', array_values(array_filter(array_map(
                fn (string $publicId): ?int => $this->groups->findByPublicId($publicId)?->id,
                $filters['group'],
            ))));
        }

        if ($filters['status'] !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if ($filters['published'] !== null) {
            $filters['published'] ? $query->whereNotNull('published_at') : $query->whereNull('published_at');
        }

        $page = $query->orderBy('created_at', str_starts_with($filters['sort'], '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page']);

        $rows = collect($page->items());
        $this->groups->findManyById($rows->pluck('group_id')->map(fn ($id): int => (int) $id)->all());

        return ['page' => $page, 'periods' => $this->periodsById($rows->pluck('evaluation_period_id')->map(fn ($id): int => (int) $id)->all())];
    }

    /** Detalle con ámbito de `evaluacion`: fuera de él, `404` idéntico al de inexistente (`RN-CALIF-05`). */
    public function find(string $publicId, User $actor, PermissionDecision $decision): GroupEvaluation
    {
        $evaluation = $this->scopedQuery->constrain(GroupEvaluation::query(), 'evaluacion', $decision, $actor)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $this->years->forRow((int) $evaluation->academic_year_id, $actor);

        return $evaluation;
    }

    /**
     * La fila de una ruta de calificaciones, **sin** ámbito de `evaluacion`: el alcance sobre las notas lo decide
     * `GradeService` con el permiso `calificacion`. Curso ilegible ⇒ `404`.
     */
    public function row(string $publicId, User $actor): GroupEvaluation
    {
        $evaluation = GroupEvaluation::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $evaluation->academic_year_id, $actor);

        return $evaluation;
    }

    /** La evaluación de un grupo que califica, por id interno (detalle de una calificación ya autorizada). */
    public function byId(int $id): GroupEvaluation
    {
        return GroupEvaluation::query()->whereKey($id)->firstOrFail();
    }

    /**
     * Las evaluaciones de grupo de unas calificaciones ya autorizadas (historial).
     *
     * @param  list<int>  $ids
     * @return array<int, GroupEvaluation> por id interno
     */
    public function findManyById(array $ids): array
    {
        return GroupEvaluation::query()->whereKey($ids)->get()->keyBy(static fn (GroupEvaluation $e): int => (int) $e->id)->all();
    }

    /**
     * @param  list<int>  $periodIds
     * @return array<int, array{public_id: string, position: int, kind: string, name_translations: array<string, string>}> período de evaluación por id interno
     */
    public function periodsById(array $periodIds): array
    {
        $periods = [];

        foreach (EvaluationPeriod::query()->whereKey($periodIds)->get() as $period) {
            $periods[(int) $period->id] = [
                'public_id' => (string) $period->public_id,
                'position' => (int) $period->position,
                'kind' => (string) $period->kind,
                'name_translations' => array_map('strval', (array) $period->name_translations),
            ];
        }

        return $periods;
    }

    /** `RN-CALIF-33` (1): `FOR SHARE` de la fila; convive con otros `PUT` y excluye el `FOR UPDATE` del cierre. */
    public function lockForGrading(int $id): GroupEvaluation
    {
        return GroupEvaluation::query()->whereKey($id)->sharedLock()->firstOrFail();
    }

    /**
     * Emisión de boletines (`1.17-a`, `REQ-CALIF-002`): la evaluación citada en el cuerpo, **sin** ámbito de `evaluacion`
     * (el alcance de la emisión lo comprueba `ReportCardRunService` con `boletin.crear`). `null` si no existe.
     */
    public function findForEmission(string $publicId): ?GroupEvaluation
    {
        return GroupEvaluation::query()->where('public_id', $publicId)->first();
    }

    public function periodForEmission(string $publicId): ?EvaluationPeriod
    {
        return EvaluationPeriod::query()->where('public_id', $publicId)->first();
    }

    /**
     * `FOR UPDATE` y por id, como las transiciones: serializa dos emisiones y la reapertura.
     *
     * @param  list<int>  $ids
     * @return list<GroupEvaluation>
     */
    public function lockForEmission(array $ids): array
    {
        return array_values(GroupEvaluation::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->all());
    }

    /** @return list<int> */
    public function idsOfPeriod(int $evaluationPeriodId): array
    {
        return GroupEvaluation::query()->where('evaluation_period_id', $evaluationPeriodId)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Los `public_id` por id interno (representación de emisiones y boletines ya autorizados).
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function publicIdsById(array $ids): array
    {
        return GroupEvaluation::query()->whereKey($ids)->pluck('public_id', 'id')->all();
    }

    /**
     * @param  list<int>  $periodIds
     * @return array<int, int> etapa por id de período de evaluación, en una sola consulta
     */
    public function educationLevelsOfPeriods(array $periodIds): array
    {
        return EvaluationPeriod::query()->whereKey($periodIds)->pluck('education_level_id', 'id')->map(fn ($id): int => (int) $id)->all();
    }

    /** Etapa de la evaluación de grupo (la de su período de evaluación). */
    public function educationLevelOf(GroupEvaluation $evaluation): int
    {
        return (int) EvaluationPeriod::query()->whereKey($evaluation->evaluation_period_id)->firstOrFail()->education_level_id;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> `public_id` del período de evaluación por id interno
     */
    public function periodPublicIds(array $ids): array
    {
        return EvaluationPeriod::query()->whereKey($ids)->pluck('public_id', 'id')->all();
    }

    /** @return array<string, string> nombre traducible del período de evaluación */
    public function periodNameTranslations(int $evaluationPeriodId): array
    {
        return (array) EvaluationPeriod::query()->whereKey($evaluationPeriodId)->firstOrFail()->name_translations;
    }

    /** `RN-CALIF-13`: evaluaciones de grupo vivas del período, en todo el centro (sin ámbito de actor, como un veto). */
    public function liveCountOfPeriod(int $evaluationPeriodId): int
    {
        return GroupEvaluation::query()->where('evaluation_period_id', $evaluationPeriodId)->count();
    }

    /**
     * @param  list<string>|null  $groupPublicIds  `null` = todos los grupos vivos de la etapa
     * @return array{period: array{public_id: string, position: int, kind: string, name_translations: array<string, string>}, evaluations: list<GroupEvaluation>, created: int}
     */
    public function open(string $periodPublicId, ?array $groupPublicIds, User $actor, PermissionDecision $decision): array
    {
        $found = EvaluationPeriod::query()->where('public_id', $periodPublicId)->firstOrFail();
        $this->years->forRow((int) $found->academic_year_id, $actor);

        return DB::transaction(function () use ($found, $groupPublicIds, $actor, $decision): array {
            $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();
            $period = EvaluationPeriod::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            $hasLevelScale = GradingScaleAssignment::query()
                ->where('education_level_id', $period->education_level_id)
                ->whereNull('subject_id')
                ->exists();

            if (! $hasLevelScale) {
                throw CalifErrors::conflict('calif.conflict.scale_not_assigned');
            }

            $groups = $this->lockedGroups($period, $groupPublicIds, $actor);
            $ids = array_map(static fn (GroupSummary $g): int => $g->id, $groups);

            $existing = $this->scopedQuery->constrain(GroupEvaluation::query(), 'evaluacion', $decision, $actor)
                ->where('evaluation_period_id', $period->id)
                ->whereIn('group_id', $ids)
                ->get()
                ->keyBy('group_id');

            $evaluations = [];
            $created = 0;

            foreach ($ids as $groupId) {
                $evaluation = $existing->get($groupId);

                if ($evaluation === null) {
                    $evaluation = GroupEvaluation::create([
                        'academic_year_id' => $period->academic_year_id,
                        'evaluation_period_id' => $period->id,
                        'group_id' => $groupId,
                        'status' => 'abierta',
                    ]);
                    $created++;
                }

                $evaluations[] = $evaluation;
            }

            return ['period' => $this->periodsById([(int) $period->id])[(int) $period->id], 'evaluations' => $evaluations, 'created' => $created];
        });
    }

    /**
     * @param  list<string>|null  $publicIds
     * @return list<GroupSummary> vivos, de la etapa del período, bloqueados `FOR SHARE` y por id
     */
    private function lockedGroups(EvaluationPeriod $period, ?array $publicIds, User $actor): array
    {
        $levelId = (int) $period->education_level_id;
        $errors = new ValidationErrorBag;
        $wanted = [];

        if ($publicIds === null) {
            foreach ($this->groups->liveOfEducationLevel($levelId) as $group) {
                $wanted[$group->id] = null;
            }
        } else {
            foreach ($publicIds as $index => $publicId) {
                $field = "groups.{$index}";
                $group = $this->groups->findByPublicId($publicId);

                // Un grupo de otro curso, legible o no, es como inexistente: nunca llega a la FK compuesta.
                if ($group === null || $group->academicYearId !== (int) $period->academic_year_id) {
                    $errors->add($field, 'calif.validation.parent_not_found', 'calif.validation.parent_not_found');
                } elseif ($group->educationLevelId !== $levelId) {
                    $errors->add($field, 'calif.validation.group_not_in_level', 'calif.validation.group_not_in_level');
                } else {
                    $wanted[$group->id] = $field;
                }
            }
        }

        $errors->throwIfAny();
        ksort($wanted);
        $locked = [];

        foreach ($wanted as $id => $field) {
            $group = $this->groups->lockAliveForShare($id);

            if ($group !== null) {
                $locked[] = $group;
            } elseif ($field !== null) {
                throw CalifErrors::invalid($field, 'calif.validation.parent_not_found');
            }
        }

        return $locked;
    }
}
