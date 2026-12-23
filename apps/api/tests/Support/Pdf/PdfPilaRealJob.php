<?php

namespace Tests\Support\Pdf;

use App\Support\Files\PrivateObjectStore;
use App\Support\Pdf\PdfRenderer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Trabajo de PRUEBA de `pdf-pila-real` (REQ-CORE/servicio-pdf.md §7; REQ-CALIF-002, CA-PDF-006 y -009): en el `worker`
 * genera por el servicio `pdf` y guarda en Garage. Vive en `tests/` (`autoload-dev`): la imagen de producción no lo
 * contiene y ninguna ruta ni cola de producción lo alcanza. Lo encola `tests/Support/e2e-real-pdf.php`.
 *
 * `$kind`: `ok` (documento válido), `externo` (cita una URL externa: falla) o `ping` (no usa el PDF; comprueba que el
 * `worker` sigue atendiendo otra cola). El marcador viaja en el documento para comprobar que no acaba en ningún registro.
 */
final class PdfPilaRealJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $token,
        public readonly string $kind,
        public readonly string $marker = '',
    ) {}

    public static function cacheKey(string $token): string
    {
        return "pdf-pila-real:{$token}";
    }

    public function handle(TenantContext $tenants): void
    {
        $tenants->runFor($this->tenantId, function (): void {
            if ($this->kind === 'ping') {
                $this->record(['status' => 'ok']);

                return;
            }

            $marker = e($this->marker);
            $image = $this->kind === 'externo' ? '<img src="http://example.com/a.png" alt="">' : '';
            $pdf = app(PdfRenderer::class)->render(PdfSamples::document(
                "<h1>{$marker}</h1>{$image}<p>{$marker}</p>",
                assets: ["{$this->marker}.png" => PdfSamples::png()],
                title: $this->marker,
            ));

            $key = app(PrivateObjectStore::class)->put('pdf-pila-real', $pdf->bytes, 'pdf');
            $this->record(['status' => 'ok', 'key' => $key, 'sha256' => $pdf->sha256, 'pages' => $pdf->pages]);
        });
    }

    public function failed(?Throwable $e): void
    {
        app(TenantContext::class)->runFor($this->tenantId, function () use ($e): void {
            $this->record(['status' => 'failed', 'exception' => $e === null ? null : class_basename($e)]);
        });
    }

    /** @param  array<string, mixed>  $result */
    private function record(array $result): void
    {
        Cache::put(self::cacheKey($this->token), $result, now()->addHour());
    }
}
