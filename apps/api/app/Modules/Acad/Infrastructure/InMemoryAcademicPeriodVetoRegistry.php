<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodVeto;
use App\Modules\Acad\Domain\AcademicPeriodVetoRegistry;

/**
 * RN-ACAD-63: singleton del contenedor; cada módulo registra su veto desde su `ServiceProvider`.
 */
final class InMemoryAcademicPeriodVetoRegistry implements AcademicPeriodVetoRegistry
{
    /** @var list<AcademicPeriodVeto> */
    private array $vetoes = [];

    public function register(AcademicPeriodVeto $veto): void
    {
        $this->vetoes[] = $veto;
    }

    public function all(): array
    {
        return $this->vetoes;
    }
}
