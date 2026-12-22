<?php

namespace App\Modules\Calif\Application;

use App\Modules\Calif\Domain\Models\GradingScaleAssignment;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-15`, `CA-CALIF-005` (1.16-a): escala que rige cada asignatura de una etapa. La propia
 * de la asignatura; si no hay, la de la etapa; si no hay, ninguna (calificar es `409 scale_not_assigned`).
 */
final class ScaleResolver
{
    /**
     * @param  list<int>  $subjectIds
     * @return array<int, int|null> id de escala por id de asignatura
     */
    public function scaleIds(int $educationLevelId, array $subjectIds): array
    {
        $assignments = GradingScaleAssignment::query()->where('education_level_id', $educationLevelId)->get();
        $level = $assignments->firstWhere('subject_id', null)?->grading_scale_id;
        $result = [];

        foreach ($subjectIds as $subjectId) {
            $own = $assignments->firstWhere('subject_id', $subjectId)?->grading_scale_id;
            $scale = $own ?? $level;
            $result[$subjectId] = $scale === null ? null : (int) $scale;
        }

        return $result;
    }

    /**
     * La asignación que se aplica, bloqueada `FOR SHARE`: su cambio y su borrado la bloquean `FOR UPDATE` antes de contar
     * las notas (`RN-CALIF-16`). Exige una transacción abierta.
     */
    public function lockApplied(int $educationLevelId, int $subjectId): ?GradingScaleAssignment
    {
        $query = fn () => GradingScaleAssignment::query()->where('education_level_id', $educationLevelId)->sharedLock();

        return $query()->where('subject_id', $subjectId)->first() ?? $query()->whereNull('subject_id')->first();
    }
}
