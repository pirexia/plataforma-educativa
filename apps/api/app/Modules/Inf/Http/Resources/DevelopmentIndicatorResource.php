<?php

namespace App\Modules\Inf\Http\Resources;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Support\Authorization\PermissionResolver;
use App\Support\I18n\TranslationResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §3.1 (1.18-c): `text` en el idioma de quien llama con el respaldo de `ADR-062`; con `?all_locales=true` y
 * `informe_desarrollo.actualizar` de ámbito `todos`, el objeto completo para editar.
 *
 * @mixin DevelopmentIndicator
 */
class DevelopmentIndicatorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true);
        $full = $request->boolean('all_locales') && $request->user() !== null
            && app(PermissionResolver::class)->decide($request->user(), 'informe_desarrollo.actualizar')->isUnrestricted();

        return [
            'public_id' => $this->public_id,
            'academic_year' => app(AcademicYearDirectory::class)->findById((int) $this->academic_year_id)?->publicId,
            'area' => $this->area,
            'age_band' => $this->age_band,
            'text' => $full ? $this->text_translations
                : TranslationResolver::text((array) $this->text_translations, is_string($locale) ? $locale : null, app(TenantSettingsReader::class)->defaultLocale()),
            'position' => $this->position,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
