<?php

namespace App\Support\Pdf;

/**
 * ADR-078 §4, `RNF-MANT-007`: única puerta del producto hacia el motor de PDF. Ningún módulo conoce el motor.
 *
 * Contrato: recibe el HTML **ya resuelto** (traducido, formateado y escapado) y devuelve los bytes. No escribe en el
 * almacén, no audita ni autoriza (eso es del módulo que genera y del *endpoint* de descarga). Implementaciones:
 * `HttpPdfRenderer` (real) y `FakePdfRenderer` (doble para Pest, con las mismas reglas de plantilla y recursos).
 */
interface PdfRenderer
{
    /**
     * @throws PdfRenderingFailed el motor rechazó la entrada: no se reintenta
     * @throws PdfResourceMissing la plantilla cita un recurso que no viaja en la petición
     * @throws PdfRendererUnavailable servicio caído o tiempo agotado: se puede reintentar
     */
    public function render(PdfDocument $document): RenderedPdf;
}
