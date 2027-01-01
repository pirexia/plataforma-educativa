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

    /**
     * El período y `can_approve` los da quien construye el recurso: así no hay una consulta por fila.
     *
     * @param  array{public_id: string, position: int, kind: string, name_translations: array<string, string>}  $period
     * @param  array{issue: bool, validate: bool}  $reportCards  qué puede hacer el usuario con sus boletines (P9)
     * @param  list<array<string, mixed>>|null  $subjects  solo en el detalle
     */
    public function __construct(GroupEvaluation $resource, private readonly array $period, private readonly bool $canApprove, private readonly bool $competenciesAvailable, private readonly array $reportCards, private readonly ?array $subjects = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $group = app(GroupDirectory::class)->findById((int) $this->group_id);

        return [
            'public_id' => $this->public_id,
            'academic_year' => $this->academicYearPublicId((int) $this->academic_year_id),
            'evaluation_period' => $this->period['public_id'],
            'evaluation_period_name' => $this->resolvedName($this->period['name_translations']),
            'evaluation_period_kind' => $this->period['kind'],
            'group' => $group?->publicId,
            'group_name' => $group?->name,
            'can_approve' => $this->canApprove,
            'competencies_available' => $this->competenciesAvailable,
            'can_issue_report_cards' => $this->reportCards['issue'],
            'can_validate_report_cards' => $this->reportCards['validate'],
            'status' => $this->status,
            'closed_at' => $this->closed_at,
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ] + ($this->subjects === null ? [] : ['subjects' => $this->subjects]);
    }
}
