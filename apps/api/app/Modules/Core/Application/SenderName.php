<?php

namespace App\Modules\Core\Application;

/**
 * REQ-CORE-007, `RN-COM-09`, `CA-COM-010`: nombre visible del remitente. Rechaza
 * saltos de línea, caracteres de control, direcciones y dominios (inyección de
 * cabeceras y suplantación, `api.md §1.1`).
 */
final class SenderName
{
    public static function isSafe(string $name): bool
    {
        return trim($name) !== ''
            && mb_strlen($name) <= 200
            && preg_match('/[\p{C}\p{Zl}\p{Zp}<>@]|:\/\/|\bwww\.|[\p{L}\d-]\.(com|es|net|org|eu|info|io|de|fr)\b/iu', $name) === 0;
    }
}
