<?php

namespace App\Support\Files;

use InvalidArgumentException;

/**
 * `RN-STO-09` (REQ-CORE/almacen-objetos.md §10): único sitio donde se define el formato del prefijo de un centro en el
 * *bucket* privado. Quien ya trabaja con el centro en curso usa `TenantObjectStore`, que lo aplica solo; esta función es
 * para quien parte de un `public_id` sin `TenantContext` (la purga física de un centro, `ADR-077 §5.6`).
 */
final class TenantObjectPrefix
{
    public static function for(string $publicId): string
    {
        // Falla en cerrado: un `public_id` vacío daría `tenants//`, fuera del prefijo de cualquier centro.
        if ($publicId === '') {
            throw new InvalidArgumentException('Identificador público de centro vacío.');
        }

        return "tenants/{$publicId}/";
    }
}
