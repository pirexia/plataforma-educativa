<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-77 (1.16-a): lo que un veto de escala puede mirar. `acad` consulta los vetos al borrar la escala y al editarla
 * solo si cambia algo que afecta a calificar o a «aprobado»: campos numéricos, un valor o tramo borrado, o su
 * `is_passing` o límites (código, nombre, etiquetas, orden y altas de valores no consultan; `RN-CALIF-17`). Ids internos.
 */
final readonly class GradingScaleVetoContext
{
    /**
     * @param  list<string>  $changedFields  de `min_value`, `max_value`, `decimals`, `passing_min_value`
     * @param  list<int>  $removedValueIds
     * @param  list<int>  $changedValueIds  cambia `is_passing`, `range_min` o `range_max`
     */
    public function __construct(
        public VetoOperation $operation,
        public int $scaleId,
        public array $changedFields = [],
        public array $removedValueIds = [],
        public array $changedValueIds = [],
    ) {}
}
