<?php

namespace App\Support\Pdf;

/** ADR-078 §4 y §7.2: perfiles de conformidad propios (no las cadenas del motor). */
enum PdfProfile: string
{
    /** PDF etiquetado, objetivo PDF/UA-1. */
    case Accessible = 'accessible';

    /** PDF/A-3a, con etiquetado (ADR-078 §7.2; lo valida veraPDF en el CI). */
    case Archival = 'archival';
}
