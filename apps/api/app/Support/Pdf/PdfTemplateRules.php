<?php

namespace App\Support\Pdf;

use DOMDocument;
use DOMElement;
use SensitiveParameter;

/**
 * Reglas del servicio de PDF reproducidas en PHP para `FakePdfRenderer` (REQ-CORE/servicio-pdf.md §3.2; espejo de
 * `infra/containers/pdf/app.py`). La suite `PdfConformance` ejecuta los mismos casos contra el doble y el servicio
 * real: si cambia una regla en `app.py`, cambia aquí y allí. Donde no puede calcarse el motor, es más estricto, nunca
 * más laxo: el doble rechaza también un `url()` de una regla CSS que no se aplica a nada o un `<img>` con
 * `display:none`, que el motor no llega a cargar.
 */
final class PdfTemplateRules
{
    private const LOCALES = ['es-ES', 'en', 'de', 'fr'];

    private const MAX_IMAGE_PIXELS = 12_000_000;

    private const MAX_TOTAL_PIXELS = 24_000_000;

    private const MAX_SVG_BYTES = 512 * 1024;

    private const ASSET_NAME = '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/';

    private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /**
     * @throws PdfRenderingFailed campos o recursos inválidos
     * @throws PdfResourceMissing referencia a algo que no viaja en la petición
     */
    public static function check(#[SensitiveParameter] PdfDocument $document): void
    {
        if ($document->html === '' || $document->title === '' || ! in_array($document->locale, self::LOCALES, true)) {
            self::invalid();
        }

        $totalPixels = 0;
        foreach ($document->assets as $name => $asset) {
            if (preg_match(self::ASSET_NAME, (string) $name) !== 1) {
                self::invalid();
            }

            $totalPixels += match ($asset->type) {
                'image/png', 'image/jpeg' => self::raster($asset),
                'image/svg+xml' => self::svg($asset),
                default => self::invalid(),
            };

            if ($totalPixels > self::MAX_TOTAL_PIXELS) {
                self::invalid();
            }
        }

        $references = [...self::htmlReferences($document->html), ...self::cssReferences($document->css)];
        $seen = [];

        while ($references !== []) {
            $reference = array_pop($references);

            if (isset($seen[$reference])) {
                continue;
            }
            $seen[$reference] = true;

            $asset = $document->assets[$reference] ?? null;

            if ($asset === null) {
                throw new PdfResourceMissing;
            }

            // Un SVG usado puede a su vez citar recursos.
            if ($asset->type === 'image/svg+xml') {
                $references = [...$references, ...self::svgReferences($asset->content)];
            }
        }
    }

    private static function invalid(): never
    {
        throw new PdfRenderingFailed('invalid_request');
    }

    /** Tipo real por contenido y píxeles, sin decodificar. */
    private static function raster(PdfAsset $asset): int
    {
        $content = $asset->content;
        $png = $asset->type === 'image/png';

        if (! str_starts_with($content, $png ? "\x89PNG\r\n\x1a\n" : "\xff\xd8\xff")) {
            self::invalid();
        }

        $size = @getimagesizefromstring($content);

        if ($size === false || $size['mime'] !== $asset->type || $size[0] < 1 || $size[1] < 1) {
            self::invalid();
        }

        if ($size[0] * $size[1] > self::MAX_IMAGE_PIXELS || ($png && ! self::pngIsComplete($content))) {
            self::invalid();
        }

        return $size[0] * $size[1];
    }

    /** Como `Image.verify()` en el servicio: todos los bloques con su CRC y hasta `IEND`. */
    private static function pngIsComplete(string $content): bool
    {
        $offset = 8;
        $length = strlen($content);

        while ($offset + 12 <= $length) {
            $size = unpack('N', substr($content, $offset, 4))[1];

            if ($offset + 12 + $size > $length) {
                return false;
            }

            $chunk = substr($content, $offset + 4, 4 + $size);

            if (crc32($chunk) !== unpack('N', substr($content, $offset + 8 + $size, 4))[1]) {
                return false;
            }

            if (str_starts_with($chunk, 'IEND')) {
                return true;
            }

            $offset += 12 + $size;
        }

        return false;
    }

    private static function svg(PdfAsset $asset): int
    {
        if (strlen($asset->content) > self::MAX_SVG_BYTES) {
            self::invalid();
        }

        $dom = self::parseXml($asset->content);

        if ($dom === null || $dom->doctype !== null || $dom->documentElement === null
            || $dom->documentElement->localName !== 'svg' || $dom->documentElement->namespaceURI !== self::SVG_NAMESPACE) {
            self::invalid();
        }

        return 0;
    }

    private static function parseXml(string $content): ?DOMDocument
    {
        if ($content === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = $dom->loadXML($content, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $dom : null;
    }

    /** @return list<string> */
    private static function htmlReferences(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $references = [];
        $rebased = false;

        foreach ($dom->getElementsByTagName('*') as $element) {
            // Para el motor (HTML5) el contenido de estos elementos es texto o no se pinta.
            if (self::isInside($element, ['textarea', 'title', 'template'])) {
                continue;
            }

            $tag = strtolower($element->nodeName);
            $rel = preg_split('/\s+/', strtolower($element->getAttribute('rel')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $references = [...$references, ...match (true) {
                in_array($tag, ['img', 'embed'], true) => [$element->getAttribute('src')],
                // HTML5 convierte `<image>` suelto en `<img>`; dentro de `<svg>` usa `href`.
                $tag === 'image' => [$element->getAttribute('src'), ...self::svgHref($element)],
                $tag === 'object' => [$element->getAttribute('data')],
                $tag === 'link' && array_intersect($rel, ['stylesheet', 'attachment']) !== [] => [$element->getAttribute('href')],
                $tag === 'a' && in_array('attachment', $rel, true) => [$element->getAttribute('href')],
                $tag === 'feimage' => self::svgHref($element),
                default => [],
            }];

            $rebased = $rebased || ($tag === 'base' && $element->getAttribute('href') !== '');

            if ($tag === 'style') {
                $references = [...$references, ...self::cssReferences($element->textContent)];
            }

            foreach (['style', 'fill', 'stroke', 'filter', 'mask', 'clip-path'] as $attribute) {
                $references = [...$references, ...self::cssReferences($element->getAttribute($attribute))];
            }
        }

        $references = array_values(array_filter(array_map(trim(...), $references), static fn (string $r): bool => $r !== ''));

        // Con `<base href>` las referencias relativas dejan de ser nombres de recurso: el motor no las encuentra.
        if ($rebased && $references !== []) {
            throw new PdfResourceMissing;
        }

        return $references;
    }

    /** @return list<string> referencias de `href`/`xlink:href`; los fragmentos internos (`#id`) no cargan nada */
    private static function svgHref(DOMElement $element): array
    {
        $references = [];
        $base = self::xmlBase($element);

        foreach (['href', 'xlink:href'] as $attribute) {
            $value = trim($element->getAttribute($attribute));

            if ($value !== '' && ! str_starts_with($value, '#')) {
                $references[] = $base.$value;
            }
        }

        $namespaced = trim($element->getAttributeNS('http://www.w3.org/1999/xlink', 'href'));

        if ($namespaced !== '' && ! str_starts_with($namespaced, '#')) {
            $references[] = $base.$namespaced;
        }

        return $references;
    }

    /** Con `xml:base` la referencia deja de ser el nombre de un recurso: el motor no la encuentra. */
    private static function xmlBase(DOMElement $element): string
    {
        for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
            // Por nombre cualificado: `getAttribute('xml:base')` no lo encuentra en el árbol HTML.
            foreach ($node->attributes ?? [] as $attribute) {
                if ($attribute->nodeName === 'xml:base' && $attribute->nodeValue !== '') {
                    return (string) $attribute->nodeValue;
                }
            }
        }

        return '';
    }

    /** @param  list<string>  $tags */
    private static function isInside(DOMElement $element, array $tags): bool
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if (in_array(strtolower($node->nodeName), $tags, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function svgReferences(string $content): array
    {
        $dom = self::parseXml($content);

        if ($dom === null) {
            return [];
        }

        $references = [];

        // Lo único que el motor carga desde un SVG: imágenes y fuentes de `@font-face` (no `<use>` externo, ni `url()`
        // de pintura, ni `@import`).
        foreach ($dom->getElementsByTagName('*') as $element) {
            if ($element->localName === 'image') {
                $references = [...$references, ...self::svgHref($element)];
            }

            if ($element->localName === 'style') {
                preg_match_all('~@font-face\s*\{[^}]*\}~i', $element->textContent, $fonts);
                $references = [...$references, ...self::cssReferences(implode(' ', $fonts[0]))];
            }
        }

        return $references;
    }

    /** @return list<string> destinos de `url()` y `@import`; `url(#id)` es interno */
    private static function cssReferences(string $css): array
    {
        if ($css === '') {
            return [];
        }

        $css = (string) preg_replace('~/\*.*?(\*/|\z)~s', ' ', $css);
        // Los escapes de CSS valen también en `url` y `@import`: el motor los resuelve antes de cargar.
        $css = (string) preg_replace_callback(
            '~\\\\(?:([0-9a-f]{1,6})[ \t\r\n\f]?|([^\r\n\f]))~i',
            static fn (array $m): string => isset($m[2]) ? $m[2] : (string) mb_chr((int) hexdec($m[1]), 'UTF-8'),
            $css,
        );
        preg_match_all(
            '~url\(\s*(?|"([^"]*)"|\'([^\']*)\'|([^)\s]*))\s*\)|@import\s+(?|"([^"]*)"|\'([^\']*)\')~i',
            $css,
            $matches,
            PREG_SET_ORDER,
        );

        $references = [];

        foreach ($matches as $match) {
            // Grupo 1: `url()`; grupo 2: `@import "..."`.
            $reference = trim(($match[2] ?? '') !== '' ? $match[2] : $match[1]);

            if ($reference !== '' && ! str_starts_with($reference, '#')) {
                $references[] = $reference;
            }
        }

        return $references;
    }
}
