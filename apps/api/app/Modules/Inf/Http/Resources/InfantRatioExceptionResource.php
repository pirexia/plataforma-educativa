<?php

namespace App\Modules\Inf\Http\Resources;

use App\Modules\Inf\Domain\Models\InfantRatioException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.5 (1.18-a2): una concesión con su desenlace. El atributo `view` lo pone
 * `InfantRatioExceptionService::attachViews()`.
 *
 * @mixin InfantRatioException
 */
class InfantRatioExceptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return (array) $this->getAttribute('view');
    }
}
