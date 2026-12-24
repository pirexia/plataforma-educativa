<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/competencias-1.16-c.md §7 (1.16-c1). El detalle (`withCompetencies()`) añade competencias y descriptores.
 *
 * @mixin CompetencyCatalog
 */
class CompetencyCatalogResource extends JsonResource
{
    use ResolvesCalif;

    private bool $detail = false;

    public function withCompetencies(): self
    {
        $this->detail = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $levelId = (int) $this->education_level_id;
        $data = [
            'public_id' => $this->public_id,
            'academic_year' => $this->academicYearPublicId((int) $this->academic_year_id),
            'education_level' => (app(EducationLevelDirectory::class)->findManyById([$levelId])[$levelId] ?? null)?->publicId,
            'grading_scale' => $this->grading_scale_id === null ? null : app(GradingScaleDirectory::class)->findById((int) $this->grading_scale_id)?->publicId,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];

        if ($this->detail) {
            $data['competencies'] = CompetencyResource::collection($this->competencies()->with('descriptors')->get())->resolve($request);
        }

        return $data;
    }
}
