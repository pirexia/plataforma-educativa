<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * Servicio de PDF sin configurar, caído o que no responde a tiempo: el trabajo decide si reintenta. `$reason` es
 * `not_configured`, `unreachable`, `server_error` o `unexpected_response`. No encadena la excepción original: la de la
 * petición HTTP conserva el cuerpo, que lleva datos personales.
 */
final class PdfRendererUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Servicio de PDF no disponible: {$reason}.");
    }
}
