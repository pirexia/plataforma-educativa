<?php

namespace App\Modules\FamUnit\Http\Resources;

use App\Modules\FamUnit\Application\FamilyRefs;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAgeRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-PRL/api.md §8.9.2: `public_id`, `stage`, `min_age_years`, `updated_at`, `updated_by`.
 *
 * @mixin AutonomousExitAgeRule
 */
class AutonomousExitAgeRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'stage' => $this->stage,
            'min_age_years' => $this->min_age_years,
            'updated_at' => $this->updated_at,
            'updated_by' => $this->updated_by === null ? null : app(FamilyRefs::class)->actorPublicId((int) $this->updated_by),
        ];
    }
}
