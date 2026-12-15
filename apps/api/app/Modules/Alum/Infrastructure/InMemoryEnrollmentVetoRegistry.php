<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoRegistry;

/** §7.2 (1.13-a1): singleton del contenedor; cada módulo registra su veto desde su `ServiceProvider`. */
final class InMemoryEnrollmentVetoRegistry implements EnrollmentVetoRegistry
{
    /** @var list<EnrollmentVeto> */
    private array $vetoes = [];

    public function register(EnrollmentVeto $veto): void
    {
        $this->vetoes[] = $veto;
    }

    public function all(): array
    {
        return $this->vetoes;
    }
}
