<?php

namespace App\Support\Pdf;

/** ADR-078 §4: resultado de la generación. La huella SHA-256 se calcula aquí, en PHP, no la da el servicio. */
final readonly class RenderedPdf
{
    public string $sha256;

    public function __construct(
        public string $bytes,
        public int $pages,
        public PdfProfile $profile,
    ) {
        $this->sha256 = hash('sha256', $bytes);
    }
}
