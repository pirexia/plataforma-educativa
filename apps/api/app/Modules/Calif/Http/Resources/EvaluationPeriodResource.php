<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/api.md §2 (1.16-a).
 *
 * @mixin EvaluationPeriod
 */
class EvaluationPeriodResource extends JsonResource
{
    use ResolvesCalif;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $levelId = (int) $this->education_level_id;

        return [
            'public_id' => $this->public_id,
            'academic_year' => $this->academicYearPublicId((int) $this->academic_year_id),
            'education_level' => (app(EducationLevelDirectory::class)->findManyById([$levelId])[$levelId] ?? null)?->publicId,
            'kind' => $this->kind,
            'academic_period' => $this->academic_period_id === null ? null : app(AcademicPeriodDirectory::class)->findById((int) $this->academic_period_id)?->publicId,
            'position' => $this->position,
            'name' => $this->resolvedName($this->name_translations),
            'name_translations' => $this->name_translations,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
