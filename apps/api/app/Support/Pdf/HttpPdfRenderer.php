<?php

namespace App\Support\Pdf;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * ADR-078 §4: único adaptador real, contra el servicio `pdf` (REQ-CORE/servicio-pdf.md §3.1). No reintenta (lo decide
 * el trabajo), no registra el contenido y no sigue redirecciones ni usa proxy (los datos solo van al servicio).
 */
final class HttpPdfRenderer implements PdfRenderer
{
    public function render(#[SensitiveParameter] PdfDocument $document): RenderedPdf
    {
        $url = (string) config('pdf.url');

        if ($url === '') {
            throw new PdfRendererUnavailable('not_configured');
        }

        $body = PdfPayload::encode($document, (int) config('pdf.max_body_bytes'));

        try {
            $response = Http::baseUrl($url)
                ->timeout((int) config('pdf.timeout_seconds'))
                ->connectTimeout((int) config('pdf.connect_timeout_seconds'))
                ->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->withBody($body, 'application/json')
                ->post('/render');
        } catch (Throwable) {
            throw new PdfRendererUnavailable('unreachable');
        }

        return match ($response->status()) {
            200 => $this->result($response, $document->profile),
            400 => throw new PdfRenderingFailed('invalid_request'),
            413 => throw new PdfRenderingFailed('too_large'),
            422 => $response->json('code') === 'resource_missing'
                ? throw new PdfResourceMissing
                : throw new PdfRenderingFailed('render_failed'),
            default => throw new PdfRendererUnavailable($response->status() >= 500 ? 'server_error' : 'unexpected_response'),
        };
    }

    private function result(Response $response, PdfProfile $profile): RenderedPdf
    {
        $bytes = $response->body();
        $pages = (int) $response->header('X-Pdf-Pages');

        if (! str_starts_with($bytes, '%PDF-') || $pages < 1 || $response->header('X-Pdf-Profile') !== $profile->value) {
            throw new PdfRendererUnavailable('unexpected_response');
        }

        return new RenderedPdf($bytes, $pages, $profile);
    }
}
