<?php

namespace App\Modules\Core\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Core\Domain\NotificationTypeDescriptor;

/**
 * REQ-CORE-007, `RN-COM-07`, `INV-009`: compone el texto de un aviso a partir
 * de la clave del tipo y sus parámetros, en el idioma del destinatario. Claves:
 * `<módulo>.notifications.<nombre>.{subject,title,body}`. El asunto solo recibe
 * los `subject_params` del tipo (`RN-COM-08`).
 */
final class NotificationTextComposer
{
    /** Código de idioma del negocio (`es-ES`) a la carpeta de `lang/`. */
    public static function languageFor(string $locale): string
    {
        return ResolveApiLocale::TO_LARAVEL_LOCALE[$locale] ?? 'es';
    }

    public static function key(string $typeCode, string $part): string
    {
        [$module, $name] = explode('.', $typeCode, 2);

        return "{$module}.notifications.{$name}.{$part}";
    }

    /** @param array<string, string|int> $params */
    public function subject(NotificationTypeDescriptor $type, array $params, string $locale): string
    {
        return $this->translate($type->code, 'subject', array_intersect_key($params, array_flip($type->subjectParams)), $locale);
    }

    /** @param array<string, string|int> $params */
    public function title(NotificationTypeDescriptor $type, array $params, string $locale): string
    {
        return $this->translate($type->code, 'title', $params, $locale);
    }

    /** @param array<string, string|int> $params */
    public function body(NotificationTypeDescriptor $type, array $params, string $locale): string
    {
        return $this->translate($type->code, 'body', $params, $locale);
    }

    /** @param array<string, string|int> $params */
    private function translate(string $typeCode, string $part, array $params, string $locale): string
    {
        return (string) __(self::key($typeCode, $part), $params, self::languageFor($locale));
    }
}
