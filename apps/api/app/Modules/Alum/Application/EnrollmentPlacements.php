<?php

namespace App\Modules\Alum\Application;

use App\Modules\Alum\Domain\EnrollmentPlacement;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Support\Modules\ModuleAvailability;

/**
 * §13.2.2 punto 1 (1.18-a2): único sitio de `alum` que ejecuta las contribuciones posteriores a guardar. Solo las de
 * módulos utilizables en el centro (`ModuleAvailability::isEnabled()`, `RN-CURSO-60`).
 */
final class EnrollmentPlacements
{
    public function __construct(
        private readonly EnrollmentPlacementContributionRegistry $registry,
        private readonly ModuleAvailability $modules,
    ) {}

    /**
     * Llamar tras `save()` y dentro de la misma transacción. Sin grupo no hace nada. Lo que lance una contribución se
     * propaga tal cual y revierte la operación.
     */
    public function placed(Enrollment $enrollment, ?int $fromGroupId): void
    {
        if ($enrollment->group_id === null) {
            return;
        }

        $placement = new EnrollmentPlacement((int) $enrollment->id, (int) $enrollment->student_id, (int) $enrollment->academic_year_id, (int) $enrollment->course_id, $fromGroupId, (int) $enrollment->group_id);

        foreach ($this->registry->all() as $contribution) {
            if ($this->modules->isEnabled($contribution->moduleCode())) {
                $contribution->afterPlacement($placement);
            }
        }
    }
}
