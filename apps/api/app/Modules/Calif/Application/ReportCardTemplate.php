<?php

namespace App\Modules\Calif\Application;

use App\Http\Middleware\ResolveApiLocale;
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
    private const LOGO_NAMES = ['image/svg+xml' => 'logo.svg', 'image/png' => 'logo.png'];

    /**
     * @param  array{centre: string, student: string, course: string, group: string, evaluation: string, rows: list<array{subject: string, value: string, comment: string}>, tutors: list<string>, footer: string}  $data
     */
    public function document(string $locale, array $data, ?PdfAsset $logo = null): PdfDocument
    {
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
}
