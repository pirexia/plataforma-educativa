<?php

namespace Tests\Support\Pdf;

use App\Support\Pdf\PdfAsset;
use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfProfile;

/** Documentos y recursos sintéticos de los tests de PDF (sin datos personales). */
final class PdfSamples
{
    public static function document(
        string $body = '<p>Documento sintético: ñ ç ß œ € ·</p>',
        string $css = '',
        array $assets = [],
        string $locale = 'es-ES',
        PdfProfile $profile = PdfProfile::Accessible,
        string $title = 'Prueba sintética',
        string $head = '',
    ): PdfDocument {
        $html = "<!DOCTYPE html><html lang=\"{$locale}\"><head><meta charset=\"utf-8\"><title>Prueba</title>{$head}</head>"
            ."<body>{$body}</body></html>";

        return new PdfDocument($html, $locale, $profile, $title, $css, $assets);
    }

    /** PNG gris de 1 bit, sin `gd`. */
    public static function png(int $width = 10, int $height = 10): PdfAsset
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\0", intdiv($width + 7, 8)), $height);

        return new PdfAsset('image/png', "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress($rows))
            .$chunk('IEND', ''));
    }

    /** JPEG gris de 1×1. */
    public static function jpeg(): PdfAsset
    {
        return new PdfAsset('image/jpeg', (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////'
            .'wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=',
            true,
        ));
    }

    public static function svg(string $inner = '<rect width="10" height="10"/>'): PdfAsset
    {
        return new PdfAsset('image/svg+xml', "<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xlink=\"http://www.w3.org/1999/xlink\" width=\"10\" height=\"10\">{$inner}</svg>");
    }

    public static function eps(string $type = 'image/png'): PdfAsset
    {
        return new PdfAsset($type, "%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 10 10\nshowpage\n");
    }
}
