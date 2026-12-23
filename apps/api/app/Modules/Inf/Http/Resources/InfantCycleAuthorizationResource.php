<?php

namespace App\Modules\Inf\Http\Resources;

use App\Modules\Inf\Application\InfantCycleAuthorizationService;
use App\Modules\Inf\Domain\Models\InfantCycleAuthorization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.7 (1.18-a2). `state` se calcula en cada respuesta.
 *
 * @mixin InfantCycleAuthorization
 */
class InfantCycleAuthorizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var InfantCycleAuthorization $authorization */
        $authorization = $this->resource;

        return [
            'public_id' => $this->public_id,
            'reference' => $this->reference,
            'issuing_body' => $this->issuing_body,
            'valid_from' => $this->valid_from->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'notes' => $this->notes,
            'state' => app(InfantCycleAuthorizationService::class)->state($authorization)->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
