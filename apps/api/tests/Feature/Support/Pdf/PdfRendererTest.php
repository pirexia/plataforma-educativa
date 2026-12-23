<?php

use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\HttpPdfRenderer;
use App\Support\Pdf\PdfAsset;
use App\Support\Pdf\PdfProfile;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfRendererUnavailable;
use App\Support\Pdf\PdfRenderingFailed;
use App\Support\Pdf\PdfResourceMissing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Pdf\PdfSamples;

/*
 * ADR-078 §4 y REQ-CORE/servicio-pdf.md §3 (REQ-CALIF-002): adaptador y doble sin el contenedor. La paridad con el
 * servicio real está en tests/PdfConformance.
 */

beforeEach(function (): void {
    config(['pdf.url' => 'http://pdf.test:8000']);
    Http::preventStrayRequests();
});

test('REQ-CALIF-002: PdfRenderer resuelve al adaptador HTTP y la configuración cumple los tiempos', function (): void {
    expect(app(PdfRenderer::class))->toBeInstanceOf(HttpPdfRenderer::class)
        ->and(config('pdf.timeout_seconds'))->toBe(75)
        ->and(config('pdf.max_body_bytes'))->toBe(8 * 1024 * 1024);
});

test('CA-PDF-011 (REQ-CALIF-002): el adaptador envía el contrato y calcula la huella en PHP', function (): void {
    Http::fake(['pdf.test:8000/render' => Http::response('%PDF-1.7 x', 200, ['X-Pdf-Pages' => '3', 'X-Pdf-Profile' => 'archival'])]);

    $pdf = app(PdfRenderer::class)->render(PdfSamples::document(profile: PdfProfile::Archival, locale: 'de'));

    expect($pdf->pages)->toBe(3)
        ->and($pdf->profile)->toBe(PdfProfile::Archival)
        ->and($pdf->sha256)->toBe(hash('sha256', '%PDF-1.7 x'));

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true);

        return $request->url() === 'http://pdf.test:8000/render'
            && array_keys($body) === ['html', 'css', 'locale', 'profile', 'title', 'assets']
            && $body['locale'] === 'de' && $body['profile'] === 'archival'
            && str_contains($request->body(), '"assets":{}');
    });
});

test('CA-PDF-006, -011 (REQ-CALIF-002): cada respuesta se traduce a su excepción, sin reintentos', function (int $status, ?string $code, string $class, ?string $reason): void {
    Http::fake(['*' => Http::response($code === null ? 'x' : ['code' => $code], $status)]);

    try {
        app(PdfRenderer::class)->render(PdfSamples::document());
        $this->fail('no ha lanzado');
    } catch (PdfRenderingFailed|PdfRendererUnavailable|PdfResourceMissing $e) {
        expect($e)->toBeInstanceOf($class)->and($e->reason ?? null)->toBe($reason);
    }

    Http::assertSentCount(1);
})->with([
    [400, 'invalid_request', PdfRenderingFailed::class, 'invalid_request'],
    [413, 'too_large', PdfRenderingFailed::class, 'too_large'],
    [422, 'resource_missing', PdfResourceMissing::class, null],
    [422, 'render_failed', PdfRenderingFailed::class, 'render_failed'],
    [500, null, PdfRendererUnavailable::class, 'server_error'],
    [502, null, PdfRendererUnavailable::class, 'server_error'],
    [503, null, PdfRendererUnavailable::class, 'server_error'],
    [504, null, PdfRendererUnavailable::class, 'server_error'],
    [200, null, PdfRendererUnavailable::class, 'unexpected_response'],
    [302, null, PdfRendererUnavailable::class, 'unexpected_response'],
]);

test('CA-PDF-006, -009 (REQ-CALIF-002): conexión cortada o tiempo agotado, sin arrastrar la petición', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28 MARCADOR-SINTETICO'));

    try {
        app(PdfRenderer::class)->render(PdfSamples::document('<p>MARCADOR-SINTETICO</p>'));
        $this->fail('no ha lanzado');
    } catch (PdfRendererUnavailable $e) {
        expect($e->reason)->toBe('unreachable')
            ->and($e->getPrevious())->toBeNull()
            ->and($e->getMessage())->not->toContain('MARCADOR');
    }
});

test('CA-PDF-006 (REQ-CALIF-002): sin URL configurada no se llama a ningún sitio', function (?string $url): void {
    config(['pdf.url' => $url]);
    Http::fake();

    expect(fn () => app(PdfRenderer::class)->render(PdfSamples::document()))->toThrow(PdfRendererUnavailable::class);
    Http::assertNothingSent();
})->with([null, '']);

test('CA-PDF-005 (REQ-CALIF-002): un cuerpo de más de 8 MiB no llega a enviarse', function (): void {
    Http::fake();

    expect(fn () => app(PdfRenderer::class)->render(PdfSamples::document('<p>'.str_repeat('a', 8 * 1024 * 1024).'</p>')))
        ->toThrow(PdfRenderingFailed::class, 'too_large');
    Http::assertNothingSent();
});

test('CA-PDF-011 (REQ-CALIF-002): el doble registra lo aceptado y devuelve un PDF mínimo', function (): void {
    $fake = new FakePdfRenderer;
    $document = PdfSamples::document(assets: ['a.png' => PdfSamples::png()]);
    $pdf = $fake->render($document);

    expect($fake->documents)->toBe([$document])
        ->and($pdf->bytes)->toStartWith('%PDF-')->toEndWith("%%EOF\n")
        ->and($pdf->pages)->toBe(1)
        ->and($pdf->sha256)->toBe(hash('sha256', $pdf->bytes));
});

test('CA-PDF-003, -004, -011 (REQ-CALIF-002): el doble rechaza y no registra', function (): void {
    $fake = new FakePdfRenderer;

    expect(fn () => $fake->render(PdfSamples::document('<img src="http://example.com/a.png" alt="">')))
        ->toThrow(PdfResourceMissing::class);
    expect(fn () => $fake->render(PdfSamples::document(assets: ['a.png' => PdfSamples::eps()])))
        ->toThrow(PdfRenderingFailed::class, 'invalid_request');
    expect(fn () => $fake->render(PdfSamples::document(assets: ['a.pdf' => new PdfAsset('application/pdf', '%PDF-')])))
        ->toThrow(PdfRenderingFailed::class, 'invalid_request');
    expect($fake->documents)->toBe([]);
});
