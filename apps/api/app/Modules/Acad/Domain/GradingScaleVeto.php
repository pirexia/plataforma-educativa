<?php

namespace App\Modules\Acad\Domain;

use App\Modules\Curso\Domain\ModuleScopedContribution;

/**
 * RN-ACAD-77 (1.16-a), forma de `RN-ACAD-21`/`RN-CURSO-30`: veto sobre un recurso de `acad` (escala de calificación) que registra un módulo
 * que lo referencia. `acad` solo lo ejecuta si el módulo dueño está contratado (`RN-CURSO-60`, vía `moduleCode()`), dentro
 * de la transacción de la operación y con la fila bloqueada: **debe ser acotado** y **no puede bloquear filas de otros
 * módulos** (`RN-CURSO-32`).
 */
interface GradingScaleVeto extends ModuleScopedContribution
{
    /** @return VetoFailure|null `null` si la operación no está vetada */
    public function check(GradingScaleVetoContext $context): ?VetoFailure;
}
