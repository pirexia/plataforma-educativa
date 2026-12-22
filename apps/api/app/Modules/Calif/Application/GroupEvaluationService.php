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

    /** `RN-CALIF-13`: evaluaciones de grupo vivas del período, en todo el centro (sin ámbito de actor, como un veto). */
    public function liveCountOfPeriod(int $evaluationPeriodId): int
    {
        return GroupEvaluation::query()->where('evaluation_period_id', $evaluationPeriodId)->count();
    }

    /**
     * @param  list<string>|null  $groupPublicIds  `null` = todos los grupos vivos de la etapa
     * @return array{period: string, evaluations: list<GroupEvaluation>, created: int}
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

            return ['period' => (string) $period->public_id, 'evaluations' => $evaluations, 'created' => $created];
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

                if ($group === null || ($group->academicYearId !== (int) $period->academic_year_id && ! $this->years->isReadable($group->academicYearId, $actor))) {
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
