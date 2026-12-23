<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-INF/funcional.md §13.2.2 punto 1 (1.18-a2): registro de las contribuciones posteriores a guardar; cada módulo
 * registra la suya desde su `ServiceProvider`. Vacío hasta que alguno lo hace. Precedente: `EnrollmentVetoRegistry`.
 */
interface EnrollmentPlacementContributionRegistry
{
    public function register(EnrollmentPlacementContribution $contribution): void;

    /** @return list<EnrollmentPlacementContribution> */
    public function all(): array;
}
