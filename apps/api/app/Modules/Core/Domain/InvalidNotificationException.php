<?php

namespace App\Modules\Core\Domain;

use InvalidArgumentException;

/**
 * REQ-CORE-007: una emisión no cumple el contrato de su tipo (parámetros,
 * enlace o clave de idempotencia). Error de código del emisor. El mensaje nunca
 * incluye valores de parámetros.
 */
final class InvalidNotificationException extends InvalidArgumentException {}
