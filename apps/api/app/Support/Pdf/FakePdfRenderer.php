<?php

namespace App\Support\Pdf;

use SensitiveParameter;

/**
 * ADR-078 §4: doble para Pest (la suite no levanta el contenedor). Aplica las mismas reglas que el servicio real
 * (`PdfTemplateRules`), registra los documentos aceptados en `$documents` y devuelve un PDF mínimo válido de una página.
 */
final class FakePdfRenderer implements PdfRenderer
{
    /** @var list<PdfDocument> */
    public array $documents = [];

    public function render(#[SensitiveParameter] PdfDocument $document): RenderedPdf
    {
        PdfPayload::encode($document, (int) config('pdf.max_body_bytes'));
        PdfTemplateRules::check($document);

        $this->documents[] = $document;

        return new RenderedPdf(self::minimalPdf(), 1, $document->profile);
    }

    private static function minimalPdf(): string
    {
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
        ];

        $pdf = "%PDF-1.7\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 4\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
