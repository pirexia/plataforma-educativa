<?php

namespace App\Modules\Acad\Application;

use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;
use App\Support\Modules\ModuleAvailability;

/**
 * RN-ACAD-77: único sitio de `acad` que ejecuta los vetos sobre escala de calificación. Solo los de módulos utilizables en el centro
 * (`ModuleAvailability::isEnabled()`, `RN-CURSO-60`).
 */
final class GradingScaleVetoes
{
    public function __construct(
        private readonly GradingScaleVetoRegistry $registry,
        private readonly ModuleAvailability $modules,
    ) {}

    /**
     * Claves de dependiente de los vetos que se cumplen (sin repetir).
     *
     * @return list<string>
     */
    public function dependents(GradingScaleVetoContext $context): array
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
