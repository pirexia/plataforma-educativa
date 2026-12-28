<?php

namespace App\Modules\Acad\Application;

use App\Modules\Acad\Domain\GradingScaleVetoContext;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;

/**
 * RN-ACAD-77: único sitio de `acad` que ejecuta los vetos sobre escala de calificación. Se ejecutan todos, también los
 * de módulos no utilizables en el centro, cuyos datos se conservan (`RMOD-003`, #1143).
 */
final class GradingScaleVetoes
{
    public function __construct(private readonly GradingScaleVetoRegistry $registry) {}

    /**
     * Claves de dependiente de los vetos que se cumplen (sin repetir).
     *
     * @return list<string>
     */
    public function dependents(GradingScaleVetoContext $context): array
    {
        $dependents = [];

        foreach ($this->registry->all() as $veto) {
            $failure = $veto->check($context);

            if ($failure !== null && ! in_array($failure->dependent, $dependents, true)) {
                $dependents[] = $failure->dependent;
            }
        }

        return $dependents;
    }
}
