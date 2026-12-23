<?php

namespace App\Modules\Inf\Http\Resources;

use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.3 (1.18-a1).
 *
 * @mixin InfantRatioRule
 */
class InfantRatioRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'academic_year' => app(AcademicYearDirectory::class)->findById((int) $this->academic_year_id)?->publicId,
            'age_band' => $this->age_band,
            'max_students_per_group' => $this->max_students_per_group,
            'legal_reference' => $this->legal_reference,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
