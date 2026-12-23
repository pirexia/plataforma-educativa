<?php

use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\HttpPdfRenderer;
use App\Support\Pdf\PdfAsset;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfProfile;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfRendererUnavailable;
use App\Support\Pdf\PdfRenderingFailed;
use App\Support\Pdf\PdfResourceMissing;
use Illuminate\Support\Facades\Http;
use Tests\Support\Pdf\PdfSamples;

/*
 * ADR-078 §4, regla 4, y REQ-CORE/servicio-pdf.md §5 (CA-PDF-003 a -005, -007, -010, -011; REQ-CALIF-002): los mismos
 * casos contra `FakePdfRenderer` y contra `HttpPdfRenderer` con el servicio `pdf` real. Fuera de `composer test`
 * (`composer test:pdf-conformance`).
 *
 * Se salta (no falla) sin `PDF_CONFORMANCE_ENABLED=1`; con él usa `PDF_RENDERER_URL`. `PDF_CONFORMANCE_CANARY_HOST`
 * (dirección por la que el contenedor alcanza a este proceso) activa la comprobación de que no sale ninguna petición.
 */

beforeEach(function (): void {
    if (env('PDF_CONFORMANCE_ENABLED') !== '1') {
        $this->markTestSkipped('Conformidad de PDF desactivada: define PDF_CONFORMANCE_ENABLED=1 y PDF_RENDERER_URL (ADR-078 §4).');
    }

    expect((string) config('pdf.url'))->not->toBe('', 'falta PDF_RENDERER_URL');
});

$renderers = ['doble' => [FakePdfRenderer::class], 'servicio real' => [HttpPdfRenderer::class]];

/**
 * Casos compartidos. Cada uno: [documento, resultado]; `ok`, `missing` o el motivo de `PdfRenderingFailed`.
 *
 * @return array<string, array{Closure(): PdfDocument, string}>
 */
function pdfCases(): array
{
    $doc = fn (mixed ...$args): Closure => fn (): PdfDocument => PdfSamples::document(...$args);
    $img = fn (string $src): Closure => fn (): PdfDocument => PdfSamples::document("<p><img src=\"{$src}\" alt=\"x\"></p>");
    $asset = fn (string $name, Closure $make): Closure => fn (): PdfDocument => PdfSamples::document(
        "<p><img src=\"{$name}\" alt=\"x\"></p>",
        assets: [$name => $make()],
    );
    // Recurso declarado y sin usar: la regla es del recurso, no de la referencia.
    $declared = fn (string $name, Closure $make): Closure => fn (): PdfDocument => PdfSamples::document(assets: [$name => $make()]);

    return [
        // Aceptados
        'texto plano en es-ES' => [$doc(), 'ok'],
        'en' => [$doc(locale: 'en'), 'ok'],
        'de' => [$doc(locale: 'de'), 'ok'],
        'fr' => [$doc(locale: 'fr'), 'ok'],
        'perfil archival' => [$doc(profile: PdfProfile::Archival), 'ok'],
        'PNG declarado' => [$asset('logo.png', fn () => PdfSamples::png()), 'ok'],
        'JPEG declarado' => [$asset('logo.jpg', fn () => PdfSamples::jpeg()), 'ok'],
        'SVG declarado' => [$asset('logo.svg', fn () => PdfSamples::svg()), 'ok'],
        'url() a un recurso declarado' => [fn () => PdfSamples::document(
            '<p class="a">x</p>',
            css: '.a { background-image: url("fondo.png"); }',
            assets: ['fondo.png' => PdfSamples::png()],
        ), 'ok'],
        'style en línea con recurso declarado' => [fn () => PdfSamples::document(
            '<p style="background-image: url(fondo.png)">x</p>',
            assets: ['fondo.png' => PdfSamples::png()],
        ), 'ok'],
        'un enlace no descarga nada' => [$doc('<p><a href="http://example.com/x">enlace</a></p>'), 'ok'],
        'url() en un comentario CSS' => [$doc(css: '/* url(http://example.com/x.png) */ p { color: black; }'), 'ok'],
        // CA-PDF-010: el dato escapado sale como texto; si se interpretara, la imagen externa daría `missing`.
        'HTML hostil escapado' => [$doc('<p>'.htmlspecialchars('"><img src="http://example.com/a.png"><script>x()</script> @import "http://e/a.css";', ENT_QUOTES).'</p>'), 'ok'],

        // CA-PDF-003: nada de fuera de la petición
        'http' => [$img('http://example.com/a.png'), 'missing'],
        'https' => [$img('https://example.com/a.png'), 'missing'],
        'file' => [$img('file:///etc/passwd'), 'missing'],
        'dirección interna' => [$img('http://plataforma-postgres:5432/'), 'missing'],
        'bucle local' => [$img('http://127.0.0.1:8000/healthz'), 'missing'],
        'ruta absoluta' => [$img('/etc/passwd'), 'missing'],
        'data:' => [$img('data:image/png;base64,iVBORw0KGgo='), 'missing'],
        'recurso no declarado' => [$img('no-existe.png'), 'missing'],
        'url() externo en CSS' => [$doc('<p class="a">x</p>', css: '.a { background-image: url(http://example.com/a.png); }'), 'missing'],
        '@import remoto' => [$doc(css: '@import "http://example.com/a.css"; p { color: black; }'), 'missing'],
        'style con URL externa' => [$doc('<p style="background-image: url(\'http://example.com/a.png\')">x</p>'), 'missing'],
        'hoja enlazada' => [$doc(head: '<link rel="stylesheet" href="http://example.com/a.css">'), 'missing'],
        'object' => [$doc('<object data="http://example.com/a.png"></object>'), 'missing'],
        'SVG en línea con imagen externa' => [$doc('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><image href="http://example.com/a.png" width="10" height="10"/></svg>'), 'missing'],
        'SVG declarado con imagen externa' => [fn () => PdfSamples::document(
            '<p><img src="a.svg" alt="x"></p>',
            assets: ['a.svg' => PdfSamples::svg('<image href="http://example.com/a.png" width="10" height="10"/>')],
        ), 'missing'],

        // Vías menos evidentes: el doble no puede ser más laxo que el motor.
        '<image> suelto en HTML' => [$doc('<image src="http://example.com/a.png">'), 'missing'],
        'url() con escape CSS' => [$doc('<p style="background-image: u\\72l(http://example.com/a.png)">x</p>'), 'missing'],
        '@font-face externo en <style>' => [$doc(head: '<style>@font-face { font-family: Z; src: url(http://example.com/f.ttf); } p { font-family: Z; }</style>'), 'missing'],
        'adjunto' => [$doc('<p><a rel="attachment" href="http://example.com/a">x</a></p>'), 'missing'],
        'xml:base' => [fn () => PdfSamples::document(
            '<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><image xml:base="http://example.com/" href="a.png" width="9" height="9"/></svg>',
            assets: ['a.png' => PdfSamples::png()],
        ), 'missing'],
        'img dentro de textarea es texto' => [$doc('<textarea><img src="http://example.com/a.png"></textarea>'), 'ok'],
        '<use> externo no se carga' => [$doc('<svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><use href="http://example.com/a.svg#r"/></svg>'), 'ok'],
        'url() de pintura en un SVG declarado no se carga' => [fn () => PdfSamples::document(
            '<p><img src="a.svg" alt="x"></p>',
            assets: ['a.svg' => PdfSamples::svg('<rect width="9" height="9" style="fill:url(http://example.com/g.svg#g)"/>')],
        ), 'ok'],

        // CA-PDF-004: tipos no permitidos
        'EPS declarado como PNG' => [$declared('a.png', fn () => PdfSamples::eps()), 'invalid_request'],
        'EPS con su tipo' => [$declared('a.eps', fn () => PdfSamples::eps('application/postscript')), 'invalid_request'],
        'GIF' => [$declared('a.gif', fn () => new PdfAsset('image/gif', "GIF89a\1\0\1\0\0\0\0;")), 'invalid_request'],
        'PNG declarado como JPEG' => [$declared('a.jpg', fn () => new PdfAsset('image/jpeg', PdfSamples::png()->content)), 'invalid_request'],
        'PNG truncado' => [$declared('a.png', fn () => new PdfAsset('image/png', substr(PdfSamples::png()->content, 0, 40))), 'invalid_request'],
        'PNG de más de 12 Mpx' => [$declared('a.png', fn () => PdfSamples::png(4000, 3001)), 'invalid_request'],
        'más de 24 Mpx en total' => [fn () => PdfSamples::document(assets: [
            'a.png' => PdfSamples::png(3000, 3000),
            'b.png' => PdfSamples::png(3000, 3000),
            'c.png' => PdfSamples::png(3000, 3000),
        ]), 'invalid_request'],
        'SVG con DOCTYPE' => [$declared('a.svg', fn () => new PdfAsset('image/svg+xml', '<!DOCTYPE svg><svg xmlns="http://www.w3.org/2000/svg"/>')), 'invalid_request'],
        'SVG de más de 512 KiB' => [$declared('a.svg', fn () => PdfSamples::svg('<!--'.str_repeat('a', 512 * 1024).'-->')), 'invalid_request'],
        'SVG con otra raíz' => [$declared('a.svg', fn () => new PdfAsset('image/svg+xml', '<html/>')), 'invalid_request'],
        'nombre con barra' => [$declared('../a.png', fn () => PdfSamples::png()), 'invalid_request'],
        'nombre de más de 100' => [$declared(str_repeat('a', 101), fn () => PdfSamples::png()), 'invalid_request'],
        'idioma no admitido' => [$doc(locale: 'es'), 'invalid_request'],
        'título vacío' => [$doc(title: ''), 'invalid_request'],
        'HTML vacío' => [fn () => new PdfDocument('', 'es-ES', PdfProfile::Accessible, 'x'), 'invalid_request'],
        'texto que no es UTF-8' => [$doc("<p>\xff</p>"), 'invalid_request'],

        // CA-PDF-005
        'cuerpo de más de 8 MiB' => [$doc('<p>'.str_repeat('a', 8 * 1024 * 1024).'</p>'), 'too_large'],
    ];
}

/** Resultado de generar, en el mismo vocabulario que los casos. */
function pdfOutcome(PdfRenderer $renderer, PdfDocument $document): string
{
    try {
        $pdf = $renderer->render($document);
    } catch (PdfResourceMissing) {
        return 'missing';
    } catch (PdfRenderingFailed $e) {
        return $e->reason;
    }

    expect($pdf->bytes)->toStartWith('%PDF-')
        ->and($pdf->pages)->toBeGreaterThanOrEqual(1)
        ->and($pdf->profile)->toBe($document->profile)
        ->and($pdf->sha256)->toBe(hash('sha256', $pdf->bytes));

    return 'ok';
}

test('CA-PDF-003, -004, -005, -010, -011 (REQ-CALIF-002): el doble y el servicio aceptan y rechazan lo mismo', function (string $renderer, string $name): void {
    [$make, $expected] = pdfCases()[$name];

    expect(pdfOutcome(new $renderer, $make()))->toBe($expected);
})->with($renderers)->with(array_keys(pdfCases()));

test('CA-PDF-003 (REQ-CALIF-002): una referencia externa no provoca ninguna petición', function (): void {
    $host = (string) env('PDF_CONFORMANCE_CANARY_HOST');

    if ($host === '') {
        $this->markTestSkipped('Define PDF_CONFORMANCE_CANARY_HOST para vigilar las peticiones salientes del servicio.');
    }

    $server = stream_socket_server('tcp://0.0.0.0:0', $errno, $error);
    expect($server)->not->toBeFalse();
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
    $url = "http://{$host}:{$port}/canario";

    foreach ([
        PdfSamples::document("<p><img src=\"{$url}\" alt=\"x\"></p>"),
        PdfSamples::document('<p class="a">x</p>', css: ".a { background-image: url({$url}); }"),
        PdfSamples::document(css: "@import \"{$url}\"; p { color: black; }"),
    ] as $document) {
        expect(pdfOutcome(new HttpPdfRenderer, $document))->toBe('missing');
    }

    expect(@stream_socket_accept($server, 1))->toBeFalse('el servicio ha llamado fuera');
    fclose($server);
});

test('CA-PDF-005 (REQ-CALIF-002): llamado directamente, el servicio responde 413 a un cuerpo de más de 8 MiB', function (): void {
    $response = Http::timeout(30)
        ->withBody(str_repeat(' ', 8 * 1024 * 1024 + 1), 'application/json')
        ->post(config('pdf.url').'/render');

    expect($response->status())->toBe(413)->and($response->json('code'))->toBe('too_large');
});

test('§7 de servicio-pdf (REQ-CALIF-002): la fuente Noto Sans va incrustada en el PDF', function (): void {
    $bytes = (new HttpPdfRenderer)->render(PdfSamples::document(css: 'body { font-family: "Noto Sans"; }'))->bytes;

    // Los diccionarios de fuente van en flujos comprimidos.
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $bytes, $streams);
    $text = $bytes.implode('', array_map(static fn (string $s): string => (string) @gzuncompress($s), $streams[1]));

    expect($text)->toContain('/FontFile')->toContain('Noto-Sans');
});

test('CA-PDF-006 (REQ-CALIF-002): sin servicio se obtiene PdfRendererUnavailable', function (): void {
    config(['pdf.url' => 'http://127.0.0.1:1']);

    expect(fn () => (new HttpPdfRenderer)->render(PdfSamples::document()))->toThrow(PdfRendererUnavailable::class);
});

test('CA-PDF-007 (REQ-CALIF-002): un documento de más de 60 s falla y el servicio sigue sirviendo', function (): void {
    // Cajas flexibles anidadas: el coste de maquetar crece de forma exponencial con la profundidad, sin gastar memoria.
    $depth = 30;
    $slow = PdfSamples::document(str_repeat('<div style="display:flex">', $depth).'x'.str_repeat('</div>', $depth));
    $started = microtime(true);

    expect(fn () => (new HttpPdfRenderer)->render($slow))->toThrow(PdfRendererUnavailable::class);
    expect(microtime(true) - $started)->toBeGreaterThan(55.0)->toBeLessThan(76.0);

    expect(pdfOutcome(new HttpPdfRenderer, PdfSamples::document()))->toBe('ok');
});
