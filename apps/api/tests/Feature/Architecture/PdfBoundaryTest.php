<?php

/*
 * REQ-CORE/servicio-pdf.md §3.3 (REQ-CALIF-002, CA-PDF-003: control 1 de ADR-078 §6.2): fuera de `App\Support\Pdf`
 * nadie usa el adaptador ni conoce la URL del servicio; los módulos piden `PdfRenderer`.
 */

test('REQ-CALIF-002: HttpPdfRenderer y la URL del servicio no salen de App\Support\Pdf', function (): void {
    $offenders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        // El enlace de la interfaz con su adaptador vive en AppServiceProvider.
        if (str_contains($path, '/app/Support/Pdf/') || str_ends_with($path, '/app/Providers/AppServiceProvider.php')) {
            continue;
        }

        if (preg_match('/HttpPdfRenderer|pdf\.url|PDF_RENDERER_URL/', (string) file_get_contents($path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
