<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-77: registro de vetos sobre escala de calificación. Vacío hasta que un módulo registra el suyo.
 */
interface GradingScaleVetoRegistry
{
    public function register(GradingScaleVeto $veto): void;

    /** @return list<GradingScaleVeto> */
    public function all(): array;
}
