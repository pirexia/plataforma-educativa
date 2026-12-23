<?php

/*
 * Motor de PDF (ADR-078; docs/modulos/REQ-CORE/servicio-pdf.md §3). Sin URL el adaptador lanza
 * `PdfRendererUnavailable`: no hay valor por defecto que apunte a otro sitio. Solo el `worker` la tiene definida.
 */
return [
    'url' => env('PDF_RENDERER_URL'),

    // Gunicorn corta a los 60 s < este tiempo < `--timeout=120` del worker < `retry_after` 180 s.
    'timeout_seconds' => 75,
    'connect_timeout_seconds' => 5,

    // Tope del cuerpo de la petición; el servicio aplica el mismo por `Content-Length`.
    'max_body_bytes' => 8 * 1024 * 1024,
];
