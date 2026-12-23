<?php

namespace App\Support\Pdf;

use RuntimeException;

/**
 * El motor (o el adaptador antes de llamar) rechazó la entrada: no se reintenta. `$reason` es `invalid_request`,
 * `too_large` o `render_failed`. El mensaje nunca lleva contenido del documento.
 */
final class PdfRenderingFailed extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("PDF rechazado: {$reason}.");
    }
}
