<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CALIF `OPEN-CALIF-32` (1.17-a): el logotipo del centro en curso, con su contenido. El SVG lo sube el centro y ya
 * está saneado, pero quien lo maquete lo trata como entrada no confiable (`ADR-078 §6.2`).
 */
final readonly class CentreLogo
{
    public function __construct(
        public string $contents,
        public string $mimeType,
    ) {}
}
