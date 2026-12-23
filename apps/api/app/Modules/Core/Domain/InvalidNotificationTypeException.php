<?php

namespace App\Modules\Core\Domain;

use InvalidArgumentException;

/**
 * REQ-CORE-007: la declaración de un tipo de aviso en un descriptor de módulo
 * no cumple `RN-COM-02`, `RN-COM-08` o `RN-COM-17`. Es un error de código.
 */
final class InvalidNotificationTypeException extends InvalidArgumentException {}
