<?php

namespace App\Support\Pdf;

/** ADR-078 §4 y §7.2: perfiles de conformidad propios (no las cadenas del motor). */
enum PdfProfile: string
{
    /** PDF etiquetado, objetivo PDF/UA-1. */
    case Accessible = 'accessible';

    /** PDF/A (nivel en `OPEN-PDF-03`). */
    case Archival = 'archival';
}
