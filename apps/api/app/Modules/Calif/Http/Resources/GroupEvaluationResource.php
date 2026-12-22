<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/api.md §2 (1.16-a): evaluación de grupo, con su estado y publicación. No expone quién cerró ni publicó.
 *
 * @mixin GroupEvaluation
 */
class GroupEvaluationResource extends JsonResource
{
    use ResolvesCalif;

    /** El `public_id` del período lo da quien construye el recurso: así no hay una consulta por fila. */
    /** @param  list<array<string, mixed>>|null  $subjects  solo en el detalle */
    public function __construct(GroupEvaluation $resource, private readonly string $periodPublicId, private readonly ?array $subjects = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'academic_year' => $this->academicYearPublicId((int) $this->academic_year_id),
            'evaluation_period' => $this->periodPublicId,
            'group' => app(GroupDirectory::class)->findById((int) $this->group_id)?->publicId,
            'status' => $this->status,
            'closed_at' => $this->closed_at,
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ] + ($this->subjects === null ? [] : ['subjects' => $this->subjects]);
    }
}
