{{--
    Hoja base compartida (ADR-078 §3.3, regla 3): lo específico de Paged Media vive solo aquí. Va en `<style>` y no en
    el campo `css` del documento: el servicio procesa ese campo sin `FontConfiguration` y un `@font-face` se ignoraría
    en silencio. Noto Sans va instalada en la imagen (OPEN-PDF-06).
--}}
<style>
    @page {
        size: A4;
        margin: 18mm 16mm 20mm;

        @bottom-center {
            content: element(pdf-footer);
        }
    }

    html {
        font-family: "Noto Sans";
        font-size: 10pt;
        line-height: 1.4;
        color: #1a1a1a;
    }

    body {
        margin: 0;
        hyphens: auto;
    }

    h1 { font-size: 16pt; margin: 0 0 4mm; }
    h2 { font-size: 12pt; margin: 6mm 0 2mm; }
    h3 { font-size: 10.5pt; margin: 4mm 0 2mm; }
    h1, h2, h3 { break-after: avoid; }
    p { margin: 0 0 2mm; orphans: 2; widows: 2; }
    /* PDF/A (ISO 19005-3, 6.2.8): ninguna imagen puede pedir interpolación, y el motor la pide con `auto`. */
    img { max-width: 100%; image-rendering: crisp-edges; }

    table { width: 100%; border-collapse: collapse; }
    caption { text-align: left; margin-bottom: 1mm; }
    th, td { border: 0.5pt solid #595959; padding: 1mm 2mm; text-align: left; vertical-align: top; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }

    .pdf-footer {
        position: running(pdf-footer);
        font-size: 8pt;
        text-align: center;
        color: #404040;
    }

    .pdf-page-current::after { content: counter(page); }
    .pdf-page-total::after { content: counter(pages); }
</style>
