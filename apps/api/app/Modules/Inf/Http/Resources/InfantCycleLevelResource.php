<?php

namespace App\Modules\Inf\Http\Resources;

use App\Http\Middleware\ResolveApiLocale;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Support\I18n\TranslationResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.1 (1.18-a1): solo `public_id` (`ADR-029`) y nombre resuelto (`ADR-062 §5.3`). `development_scale` (1.18-c):
 * la escala de los informes, o `null`.
 *
 * @mixin InfantCycleLevel
 */
class InfantCycleLevelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $year = app(AcademicYearDirectory::class)->findById((int) $this->academic_year_id);
        $levelId = (int) $this->education_level_id;
        $level = app(EducationLevelDirectory::class)->findManyById([$levelId])[$levelId] ?? null;
        $locale = array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true);

        $scale = $this->development_scale_id === null ? null : app(GradingScaleDirectory::class)->findById((int) $this->development_scale_id);
        $text = static fn (array $translations): string => TranslationResolver::text($translations, is_string($locale) ? $locale : null, app(TenantSettingsReader::class)->defaultLocale());

        return [
            'public_id' => $this->public_id,
            'academic_year' => $year === null ? null : ['public_id' => $year->publicId, 'code' => $year->code],
            'education_level' => $level === null ? null : [
                'public_id' => $level->publicId,
                'name' => $text($level->nameTranslations),
            ],
            'age_cutoff_date' => $this->age_cutoff_date->format('Y-m-d'),
            'development_scale' => $scale === null ? null : ['public_id' => $scale->publicId, 'name' => $text($scale->nameTranslations)],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
