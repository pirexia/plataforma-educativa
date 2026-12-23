<?php

namespace App\Modules\Inf\Domain;

/** REQ-INF/api.md §1.5 (1.18-a2): estado **calculado** de una concesión a partir de las filas anexas. */
enum ExceptionState: string
{
    case Open = 'vigente';
    case Consumed = 'consumida';
    case Cancelled = 'anulada';
}
