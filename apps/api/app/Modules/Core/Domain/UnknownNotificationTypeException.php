<?php

namespace App\Modules\Core\Domain;

use RuntimeException;

/**
 * REQ-CORE-007, `RN-COM-01`, `CA-COM-001`: se pide un tipo de aviso que ningún
 * módulo declara. Fallo en cerrado: no se crea ni se envía nada.
 */
final class UnknownNotificationTypeException extends RuntimeException
{
    public function __construct(public readonly string $typeCode)
    {
        parent::__construct("Tipo de aviso no declarado en el catálogo: «{$typeCode}» (RN-COM-01).");
    }
}
