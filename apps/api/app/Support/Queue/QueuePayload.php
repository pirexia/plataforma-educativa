<?php

namespace App\Support\Queue;

/**
 * El `payload` de `jobs` y `failed_jobs` como `jsonb` (issue #1085). `serialize()` de una propiedad `private` o
 * `protected` mete `\u0000`, que `jsonb` rechaza: un solo trabajo así hacía fallar las consultas de todos los centros.
 * Se sustituye por `\ufffd`, que mide lo mismo y deja el JSON válido. El índice de `failed_jobs` usa la misma expresión:
 * una consulta que la escriba de otro modo no lo aprovecha.
 */
final class QueuePayload
{
    public const JSONB = "replace(payload, '\\u0000', '\\ufffd')::jsonb";
}
