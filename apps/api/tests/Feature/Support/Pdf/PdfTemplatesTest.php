<?php

use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\PdfProfile;
use Tests\Support\Pdf\PdfReference;

/*
 * REQ-CORE/servicio-pdf.md §3.3 (REQ-CALIF-002, CA-PDF-001 y -011): el layout y la hoja base, con la plantilla de
 * referencia en cuatro idiomas, sin el servicio real (eso es `tests/PdfConformance`).
 */

test('CA-PDF-011 (REQ-CALIF-002): la plantilla base pasa las reglas del doble en los cuatro idiomas', function (string $locale): void {
    $document = PdfReference::document($locale, PdfProfile::Archival);

    (new FakePdfRenderer)->render($document);

    expect($document->html)
        ->toContain("<html lang=\"{$locale}\">")
        ->toContain('<title>'.PdfReference::TEXTS[$locale]['title'].'</title>')
        ->toContain(PdfReference::CHARACTERS)
        ->toContain('font-family: "Noto Sans"');
})->with(['es-ES', 'en', 'de', 'fr']);

test('INV-009 (REQ-CALIF-002): la paginación sale en el idioma del documento y no en el de la petición', function (string $locale, string $first, string $middle): void {
    app()->setLocale($locale === 'es-ES' ? 'en' : 'es');

    $html = PdfReference::document($locale, PdfProfile::Accessible)->html;

    expect($html)->toMatch(
        '/'.$first.'\s*<span class="pdf-page-current"><\/span>\s*'.$middle.'\s*<span class="pdf-page-total"><\/span>/u',
    );
})->with([
    ['es-ES', 'Página', 'de'],
    ['en', 'Page', 'of'],
    ['de', 'Seite', 'von'],
    ['fr', 'Page', 'sur'],
]);
