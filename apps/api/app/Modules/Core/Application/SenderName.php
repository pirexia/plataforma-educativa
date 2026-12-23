<?php

namespace App\Modules\Core\Application;

/**
 * REQ-CORE-007, `RN-COM-09`, `CA-COM-010`: nombre visible del remitente. Rechaza
 * saltos de línea, caracteres de control, direcciones y dominios (inyección de
 * cabeceras y suplantación, `api.md §1.1`). Se comprueba la forma NFKC, para que
 * los caracteres de ancho completo no disfracen una dirección (#1027).
 */
final class SenderName
{
    public static function isSafe(string $name): bool
    {
        if (trim($name) === '' || mb_strlen($name) > 200) {
            return false;
        }

        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_KC);

            if ($name === false) {
                return false;
            }
        } elseif (preg_match('/[＠﹫．﹒․｡]/u', $name) !== 0) {
            return false;
        }

        // `etiqueta.tld`: dos letras o más tras un punto sin espacio («C.E.I.P.» y «Sta. Ana» no lo son).
        return preg_match('/[\p{C}\p{Zl}\p{Zp}<>@。]|:\/\/|\bwww\.|[\p{L}\p{M}\d-]\.\p{L}{2,}/iu', $name) === 0;
    }
}
