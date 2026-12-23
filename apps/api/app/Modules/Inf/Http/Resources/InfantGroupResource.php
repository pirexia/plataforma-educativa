<?php

namespace App\Modules\Inf\Http\Resources;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Inf\Domain\Models\InfantGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.2 (1.18-a1).
 *
 * @mixin InfantGroup
 */
class InfantGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $groupId = (int) $this->group_id;
        $group = app(GroupDirectory::class)->findManyById([$groupId])[$groupId] ?? null;

        return [
            'public_id' => $this->public_id,
            'group' => $group === null ? null : ['public_id' => $group->publicId, 'code' => $group->code, 'name' => $group->name],
            'age_band' => $this->age_band,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
