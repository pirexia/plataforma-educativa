<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentPlacementContribution;
use App\Modules\Alum\Domain\EnrollmentPlacementContributionRegistry;

/** §13.2.2 punto 1 (1.18-a2): singleton del contenedor; cada módulo registra la suya desde su `ServiceProvider`. */
final class InMemoryEnrollmentPlacementContributionRegistry implements EnrollmentPlacementContributionRegistry
{
    /** @var list<EnrollmentPlacementContribution> */
    private array $contributions = [];

    public function register(EnrollmentPlacementContribution $contribution): void
    {
        $this->contributions[] = $contribution;
    }

    public function all(): array
    {
        return $this->contributions;
    }
}
