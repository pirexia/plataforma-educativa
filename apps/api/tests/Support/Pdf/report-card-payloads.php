<?php

/**
 * CA-CALIF-063 (REQ-CALIF-002, 1.17-a): escribe en la salida los cuerpos de `POST /render` del boletín real en los cuatro
 * idiomas, con datos sintéticos, para `infra/containers/pdf/herramientas/medir.py --plantilla`.
 *
 *   docker exec plataforma-api php tests/Support/Pdf/report-card-payloads.php > boletines.json
 */

use App\Support\Pdf\PdfPayload;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\Pdf\ReportCardSample;

require __DIR__.'/../../../vendor/autoload.php';

(require __DIR__.'/../../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

echo '['.implode(',', array_map(
    static fn (string $locale): string => PdfPayload::encode(ReportCardSample::document($locale), 8 * 1024 * 1024),
    ['es-ES', 'en', 'de', 'fr'],
)).']';
