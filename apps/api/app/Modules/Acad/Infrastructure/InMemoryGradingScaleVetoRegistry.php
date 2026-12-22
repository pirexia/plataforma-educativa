<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\GradingScaleVeto;
use App\Modules\Acad\Domain\GradingScaleVetoRegistry;

/**
 * RN-ACAD-77: singleton del contenedor; cada módulo registra su veto desde su `ServiceProvider`.
 */
final class InMemoryGradingScaleVetoRegistry implements GradingScaleVetoRegistry
{
    /** @var list<GradingScaleVeto> */
    private array $vetoes = [];

    public function register(GradingScaleVeto $veto): void
    {
        $this->vetoes[] = $veto;
    }

    public function all(): array
    {
        return $this->vetoes;
    }
}
