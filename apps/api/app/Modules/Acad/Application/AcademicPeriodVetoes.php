<?php

namespace App\Modules\Acad\Application;

use App\Modules\Acad\Domain\AcademicPeriodVetoContext;
use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;
use App\Support\Modules\ModuleAvailability;

/**
 * RN-ACAD-63: único sitio de `acad` que ejecuta los vetos sobre período lectivo. Solo los de módulos utilizables en el centro
 * (`ModuleAvailability::isEnabled()`, `RN-CURSO-60`).
 */
final class AcademicPeriodVetoes
{
    public function __construct(
        private readonly AcademicPeriodVetoRegistry $registry,
        private readonly ModuleAvailability $modules,
    ) {}

    /**
     * Claves de dependiente de los vetos que se cumplen (sin repetir).
     *
     * @return list<string>
     */
    public function dependents(AcademicPeriodVetoContext $context): array
    {
        $dependents = [];

        foreach ($this->registry->all() as $veto) {
            if (! $this->modules->isEnabled($veto->moduleCode())) {
                continue;
            }

            $failure = $veto->check($context);

            if ($failure !== null && ! in_array($failure->dependent, $dependents, true)) {
                $dependents[] = $failure->dependent;
            }
        }

        return $dependents;
    }
}
