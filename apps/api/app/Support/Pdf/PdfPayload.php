<?php

namespace App\Support\Pdf;

use JsonException;
use SensitiveParameter;

/**
 * Cuerpo de `POST /render` (REQ-CORE/servicio-pdf.md §3.1). Lo construyen igual el adaptador y el doble, para que el
 * tope de tamaño se mida sobre los mismos bytes.
 */
final class PdfPayload
{
    /** @throws PdfRenderingFailed si no se puede codificar o supera el tope */
    public static function encode(#[SensitiveParameter] PdfDocument $document, int $maxBytes): string
    {
        $assets = [];
        foreach ($document->assets as $name => $asset) {
            $assets[$name] = ['type' => $asset->type, 'content' => base64_encode($asset->content)];
        }

        try {
            $body = json_encode([
                'html' => $document->html,
                'css' => $document->css,
                'locale' => $document->locale,
                'profile' => $document->profile->value,
                'title' => $document->title,
                // Objeto aunque esté vacío o los nombres sean numéricos.
                'assets' => (object) $assets,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw new PdfRenderingFailed('invalid_request');
        }

        if (strlen($body) > $maxBytes) {
            throw new PdfRenderingFailed('too_large');
        }

        return $body;
    }
}
