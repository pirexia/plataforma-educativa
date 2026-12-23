<?php

namespace App\Modules\Core\Application;

/**
 * REQ-CORE-007, `RN-COM-09`, `OPEN-COM-35`: dirección a la que se responde. Una
 * sola dirección sin nombre, sin saltos de línea ni controles (inyección de
 * cabeceras).
 */
final class ReplyToAddress
{
    public static function isSafe(string $address): bool
    {
        return mb_strlen($address) <= 254
            && preg_match('/[\p{C}\p{Z}<>,;"]/u', $address) === 0
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }
}
