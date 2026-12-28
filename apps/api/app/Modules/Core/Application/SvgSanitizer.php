<?php

namespace App\Modules\Core\Application;

use App\Support\Api\ApiException;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * funcional.md §4.2, operacion.md §5, `RSEC-OWASP-012`. Un SVG servido
 * desde el propio dominio del centro (bucket privado, pero sin sanear
 * sería XSS con el origen del centro si algún día se sirviera inline) es
 * un vector real: se elimina `<script>`, cualquier manejador `on*`,
 * `<foreignObject>` (permite HTML embebido) y toda referencia externa
 * (`href`/`xlink:href`/`src` a otro origen, o `javascript:`).
 *
 * Sin dependencia nueva (`RNF-MANT-007`): `ext-dom`, ya presente en PHP.
 */
final class SvgSanitizer
{
    private const DANGEROUS_ELEMENTS = ['script', 'foreignObject'];

    private const URL_ATTRIBUTES = ['href', 'xlink:href', 'src'];

    public function sanitize(string $raw): string
    {
        $document = $this->parse($raw);

        $this->removeDangerousElements($document);
        $this->removeDangerousAttributes($document);

        $output = $document->saveXML($document->documentElement);

        // La salida va sin DOCTYPE: una entidad que dependiera de un DTD
        // externo quedaría sin declarar y el fichero guardado no sería XML.
        if ($output === false || $output === '' || ! $this->isWellFormed($output)) {
            $this->fail();
        }

        return $output;
    }

    private function isWellFormed(string $xml): bool
    {
        $previousSetting = libxml_use_internal_errors(true);
        $loaded = @(new DOMDocument)->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        return $loaded;
    }

    /**
     * Se comprueba **antes** de parsear (#54): libxml procesa el subconjunto
     * interno del DTD al cargar, y una bomba de entidades de parámetro de
     * unos cientos de bytes no termina. Para que la comprobación textual no
     * se esquive con otra codificación, solo se admiten las compatibles con
     * ASCII (sin NUL, empezando por «<»).
     */
    private function assertNoDtdDeclarations(string $raw): void
    {
        $text = str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw;

        if (str_contains($text, "\0") || ! str_starts_with(ltrim($text), '<')) {
            $this->fail();
        }

        $found = preg_match('/^\s*<\?xml\s[^>]*?encoding\s*=\s*["\']([^"\']*)["\']/', $text, $matches);

        // `false` es un fallo de PCRE (límite de retroceso con relleno de
        // cientos de KB): se rechaza, nunca se deja pasar.
        if ($found === false
            || ($found === 1 && ! in_array(strtolower($matches[1]), ['utf-8', 'us-ascii', 'iso-8859-1', 'iso-8859-15', 'windows-1252'], true))) {
            $this->fail();
        }

        foreach (['<!ENTITY', '<!ATTLIST', '<!ELEMENT'] as $declaration) {
            if (str_contains($text, $declaration)) {
                $this->fail();
            }
        }
    }

    private function parse(string $raw): DOMDocument
    {
        $this->assertNoDtdDeclarations($raw);

        $previousSetting = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        // Sin LIBXML_NOENT ni LIBXML_DTDLOAD no se expande ni se descarga
        // nada; LIBXML_NONET veta además cualquier acceso de red.
        $loaded = @$document->loadXML($raw, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        $root = $document->documentElement;

        if (! $loaded || $root === null || strtolower($root->localName ?? $root->nodeName) !== 'svg') {
            $this->fail();
        }

        // Un DOCTYPE con subconjunto interno es donde se declaran entidades
        // (XXE, «billion laughs»): se rechaza, no se intenta reparar (#54).
        // El DOCTYPE simple que escriben algunos editores se acepta y no sale
        // en la salida, que solo serializa el elemento raíz.
        if ($document->doctype !== null && $document->doctype->internalSubset !== null) {
            $this->fail();
        }

        return $document;
    }

    private function removeDangerousElements(DOMDocument $document): void
    {
        $xpath = new DOMXPath($document);

        foreach (self::DANGEROUS_ELEMENTS as $tagName) {
            $nodes = [];

            foreach ($xpath->query("//*[local-name()='{$tagName}']") ?: [] as $node) {
                $nodes[] = $node;
            }

            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    private function removeDangerousAttributes(DOMDocument $document): void
    {
        $xpath = new DOMXPath($document);
        $elements = [];

        foreach ($xpath->query('//*') ?: [] as $element) {
            $elements[] = $element;
        }

        foreach ($elements as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }

            $attributesToRemove = [];
            $attributes = $element->attributes;

            for ($i = 0; $i < $attributes->length; $i++) {
                $attribute = $attributes->item($i);

                if ($attribute === null) {
                    continue;
                }

                $name = strtolower($attribute->nodeName);

                if (str_starts_with($name, 'on')) {
                    $attributesToRemove[] = $attribute;

                    continue;
                }

                // Por nombre local: XLink admite cualquier prefijo (`xl:href`).
                $isUrl = in_array($name, self::URL_ATTRIBUTES, true) || strtolower((string) $attribute->localName) === 'href';

                if ($isUrl && $this->isExternalReference($attribute->nodeValue)) {
                    $attributesToRemove[] = $attribute;
                }

                // `<animate attributeName="href" values="javascript:…">` fija el enlace al animar.
                if (in_array($name, ['values', 'from', 'to', 'by'], true)
                    && str_contains(strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', (string) $attribute->nodeValue)), 'javascript:')) {
                    $attributesToRemove[] = $attribute;
                }
            }

            foreach ($attributesToRemove as $attribute) {
                $element->removeAttributeNode($attribute);
            }
        }
    }

    private function isExternalReference(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        // Los navegadores ignoran tabuladores y saltos de línea dentro de
        // una URL (`java&#9;script:`): se quitan antes de mirar el esquema.
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $value));

        if ($value === '' || str_starts_with($value, '#')) {
            return false;
        }

        $lower = strtolower($value);

        return (bool) preg_match('#^(https?:)?//#i', $value)
            || str_starts_with($lower, 'javascript:')
            || str_starts_with($lower, 'data:text/html');
    }

    private function fail(): never
    {
        throw ApiException::validation([
            'file' => [[
                'code' => 'core.validation.svg_unrepairable',
                'message' => __('core.validation.svg_unrepairable'),
                'params' => [],
            ]],
        ]);
    }
}
