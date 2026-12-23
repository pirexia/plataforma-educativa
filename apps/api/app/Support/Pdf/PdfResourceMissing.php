<?php

namespace App\Support\Pdf;

use RuntimeException;

/** La plantilla cita un recurso que no viaja en la petición (o una URL externa). No se reintenta ni nombra el recurso. */
final class PdfResourceMissing extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El documento cita un recurso que no viaja en la petición.');
    }
}
