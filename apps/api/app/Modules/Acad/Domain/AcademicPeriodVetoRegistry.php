<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-63: registro de vetos sobre período lectivo. Vacío hasta que un módulo registra el suyo.
 */
interface AcademicPeriodVetoRegistry
{
    public function register(AcademicPeriodVeto $veto): void;

    /** @return list<AcademicPeriodVeto> */
    public function all(): array;
}
