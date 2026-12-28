<?php

namespace App\Modules\Acad\Application;

use App\Modules\Acad\Domain\RetainedDataDeletionVeto;
use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\SubjectStructureDeletionVeto;
use App\Modules\Acad\Domain\VetoFailure;
use App\Support\Modules\ModuleAvailability;
use Closure;

/**
 * RN-ACAD-21: único sitio de `acad` que ejecuta los vetos de borrado. Solo los
 * de módulos utilizables en el centro (`ModuleAvailability::isEnabled()`, la
 * misma definición que usa `curso`, `RN-CURSO-60`), salvo los marcados como
 * `RetainedDataDeletionVeto`, que se ejecutan siempre (#597).
 */
final class StructureVetoes
{
    public function __construct(
        private readonly StructureDeletionVetoRegistry $registry,
        private readonly ModuleAvailability $modules,
    ) {}

    /**
     * Claves de dependiente de los vetos que se cumplen (sin repetir).
     *
     * @return list<string>
     */
    public function dependents(StructureEntity $entity, int $internalId): array
    {
        return $this->collect($entity, static fn (StructureDeletionVeto $veto): ?VetoFailure => $veto->check($internalId));
    }

    /**
     * RN-CALIF-29: vetos de retirar una asignatura de un grupo (`PUT /groups/{id}/subjects`).
     *
     * @return list<string>
     */
    public function subjectRemovalDependents(int $subjectId, int $groupId): array
    {
        return $this->collect(StructureEntity::Subject, static fn (StructureDeletionVeto $veto): ?VetoFailure => $veto instanceof SubjectStructureDeletionVeto
            ? $veto->checkGroupRemoval($subjectId, $groupId)
            : $veto->check($subjectId));
    }

    /**
     * @param  Closure(StructureDeletionVeto): ?VetoFailure  $check
     * @return list<string>
     */
    private function collect(StructureEntity $entity, Closure $check): array
    {
        $dependents = [];

        foreach ($this->registry->all() as $veto) {
            if ($veto->appliesTo() !== $entity) {
                continue;
            }

            if (! $veto instanceof RetainedDataDeletionVeto && ! $this->modules->isEnabled($veto->moduleCode())) {
                continue;
            }

            $failure = $check($veto);

            if ($failure !== null && ! in_array($failure->dependent, $dependents, true)) {
                $dependents[] = $failure->dependent;
            }
        }

        return $dependents;
    }
}
