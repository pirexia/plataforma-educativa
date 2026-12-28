<?php

namespace App\Modules\Calif\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Core\Domain\CentreLogo;
use App\Support\Pdf\PdfAsset;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfProfile;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-52` a `-54` (1.17-a T3, `REQ-CALIF-002`): maqueta un boletín a partir de datos ya
 * resueltos. Sin base de datos: la usan el generador, la conformidad (`CA-CALIF-062`) y la medición (`CA-CALIF-063`).
 * Todos los literales salen de la traducción y todos los datos van escapados. El logotipo viaja como recurso con nombre
 * y nunca incrustado en el HTML: el SVG del centro es entrada no confiable (`ADR-078 §6.2`).
 */
final class ReportCardTemplate
{
    /** Tope de píxeles del servicio: se comprueban las dimensiones antes de decodificar. */
    private const MAX_LOGO_PIXELS = 12_000_000;

    /** Lado mayor del PNG que sale de un WebP: se imprime pequeño y se recodifica por cada boletín (#1061). */
    private const MAX_LOGO_SIDE = 1000;

    private const LOGO_NAMES = ['image/svg+xml' => 'logo.svg', 'image/png' => 'logo.png'];

    /**
     * @param  array{centre: string, student: string, course: string, group: string, evaluation: string, rows: list<array{subject: string, value: string, comment: string}>, tutors: list<string>, footer: string}  $data
     */
    public function document(string $locale, array $data, ?CentreLogo $logo = null): PdfDocument
    {
        $logo = $logo === null ? null : $this->asset($logo);
        $previous = app()->getLocale();
        app()->setLocale(ResolveApiLocale::TO_LARAVEL_LOCALE[$locale] ?? 'es');

        try {
            $title = __('calif.report_card.title');
            $logoName = $logo === null ? null : (self::LOGO_NAMES[$logo->type] ?? null);

            return new PdfDocument(
                html: view('pdf.report-card', [...$data, 'locale' => $locale, 'title' => $title, 'logo' => $logoName])->render(),
                locale: $locale,
                profile: PdfProfile::Archival,
                title: $title,
                assets: $logoName === null ? [] : [$logoName => $logo],
            );
        } finally {
            app()->setLocale($previous);
        }
    }

    /** El motor no admite WebP: se convierte a PNG con `gd`. `null` si no se puede usar: el boletín sale con el nombre. */
    private function asset(CentreLogo $logo): ?PdfAsset
    {
        if ($logo->mimeType !== 'image/webp') {
            return new PdfAsset($logo->mimeType, $logo->contents);
        }

        $size = @getimagesizefromstring($logo->contents);

        if ($size === false || $size[0] * $size[1] > self::MAX_LOGO_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring($logo->contents);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        $side = max($size[0], $size[1]);

        if ($side > self::MAX_LOGO_SIDE) {
            $scaled = imagescale($image, max(1, intdiv($size[0] * self::MAX_LOGO_SIDE, $side)), max(1, intdiv($size[1] * self::MAX_LOGO_SIDE, $side)));
            $image = $scaled === false ? $image : $scaled;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return new PdfAsset('image/png', (string) ob_get_clean());
    }
}
