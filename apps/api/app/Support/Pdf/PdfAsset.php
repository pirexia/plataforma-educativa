<?php

namespace App\Support\Pdf;

/**
 * Recurso que viaja en la petición (ADR-078 §3.3, regla 2): se cita en el HTML o el CSS solo por el nombre con el que
 * se declara en `PdfDocument::$assets`. Tipos admitidos: `image/png`, `image/jpeg` e `image/svg+xml`.
 */
final readonly class PdfAsset
{
    public function __construct(
        public string $type,
        public string $content,
    ) {}
}
