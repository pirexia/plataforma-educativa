<?php

namespace App\Modules\Alum\Domain;

use App\Modules\Curso\Domain\ModuleScopedContribution;

/**
 * REQ-INF/funcional.md §13.2.2 punto 1 (1.18-a2, `OPEN-INF-31` = A): lo que un módulo hace **después** de guardar una
 * matrícula que entra en un grupo (alta con grupo, primer grupo y cambio de grupo). `alum` la llama dentro de la misma
 * transacción: si lanza, se revierte toda la operación. No decide si se permite (eso es del veto). Solo se ejecuta si su
 * módulo está contratado. No se llama en el alta sin grupo, la baja ni la anulación.
 */
interface EnrollmentPlacementContribution extends ModuleScopedContribution
{
    public function afterPlacement(EnrollmentPlacement $placement): void;
}
