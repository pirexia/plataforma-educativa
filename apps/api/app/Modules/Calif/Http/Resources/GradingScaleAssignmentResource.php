<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/api.md §2 (1.16-a). `subject` nulo = escala por defecto de la etapa.
 *
 * @mixin GradingScaleAssignment
 */
class GradingScaleAssignmentResource extends JsonResource
{
    use ResolvesCalif;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $levelId = (int) $this->education_level_id;
        $subjectId = $this->subject_id;

        return [
            'public_id' => $this->public_id,
            'academic_year' => $this->academicYearPublicId((int) $this->academic_year_id),
            'education_level' => (app(EducationLevelDirectory::class)->findManyById([$levelId])[$levelId] ?? null)?->publicId,
            'subject' => $subjectId === null ? null : (app(SubjectDirectory::class)->findManyById([$subjectId])[$subjectId] ?? null)?->publicId,
            'grading_scale' => app(GradingScaleDirectory::class)->findById((int) $this->grading_scale_id)?->publicId,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
