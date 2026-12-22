<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-63 (1.16-a): lo que un veto de período lectivo puede mirar. `acad` consulta los vetos al borrar y al editar el
 * tipo o las fechas (un cambio de nombre o de posición no los consulta); `typeChanged` y `datesChanged` son `false` en el
 * borrado. Qué cambio se veta lo decide cada módulo (`RN-CALIF-14`: borrado y tipo; las fechas se admiten).
 */
final readonly class AcademicPeriodVetoContext
{
    public function __construct(
        public VetoOperation $operation,
        public int $periodId,
        public bool $typeChanged = false,
        public bool $datesChanged = false,
    ) {}
}
