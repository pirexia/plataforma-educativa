<?php

namespace App\Modules\Inf\Domain;

/** REQ-INF/funcional.md §0.1 (`REQ-INF-001`): los tres tramos de edad del primer ciclo. */
enum AgeBand: string
{
    case ZeroToOne = '0-1';
    case OneToTwo = '1-2';
    case TwoToThree = '2-3';
}
