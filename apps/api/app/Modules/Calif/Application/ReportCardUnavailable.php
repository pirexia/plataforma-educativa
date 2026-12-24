<?php

namespace App\Modules\Calif\Application;

use RuntimeException;

/**
 * P1, P9 (1.17-a): el boletín no puede generarse y no se reintenta. `$reason` es el `failure_code`; el mensaje no lleva
 * datos.
 */
final class ReportCardUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Boletín no generado: {$reason}.");
    }
}
