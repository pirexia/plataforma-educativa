<?php

namespace App\Modules\Calif\Http\Resources;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\I18n\TranslationResolver;

/** Piezas comunes de las representaciones de `calif`: solo `public_id` (`ADR-029`) y nombre resuelto (`ADR-062 §5.3`). */
trait ResolvesCalif
{
    private function academicYearPublicId(int $academicYearId): ?string
    {
        return app(AcademicYearDirectory::class)->findById($academicYearId)?->publicId;
    }

    /** @param  array<string, string>  $translations */
    private function resolvedName(array $translations): string
    {
        return TranslationResolver::text($translations, $this->requestedLocale(), app(TenantSettingsReader::class)->defaultLocale());
    }

    /**
     * El texto resuelto y el idioma del que sale.
     *
     * @param  array<string, string>  $translations
     * @return array<string, string|null> `{<campo>, <campo>_locale}`
     */
    private function resolvedText(string $field, array $translations): array
    {
        $resolved = TranslationResolver::resolve($translations, $this->requestedLocale(), app(TenantSettingsReader::class)->defaultLocale());

        return [$field => $resolved->text ?? '', "{$field}_locale" => $resolved?->locale];
    }

    private function requestedLocale(): ?string
    {
        $requested = array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true);

        return is_string($requested) ? $requested : null;
    }
}
