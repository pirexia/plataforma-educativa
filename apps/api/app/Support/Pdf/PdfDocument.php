<?php

namespace App\Support\Pdf;

/**
 * ADR-078 §4: documento a generar, inmutable. El HTML llega resuelto (traducción, formatos y escapado hechos en la
 * aplicación). Las reglas (idioma, recursos, tamaño) las aplica quien genera, no este objeto.
 */
final readonly class PdfDocument
{
    /** @param  array<string, PdfAsset>  $assets  recursos por nombre */
    public function __construct(
        public string $html,
        public string $locale,
        public PdfProfile $profile,
        public string $title,
        public string $css = '',
        public array $assets = [],
    ) {}
}
