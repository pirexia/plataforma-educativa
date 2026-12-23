<?php

namespace App\Modules\Inf\Http\Resources;

use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-INF/api.md §1.6 (1.18-a2): una fila del registro diario. El atributo `view` lo pone
 * `InfantRatioRecordService::attachViews()`.
 *
 * @mixin InfantRatioRecord
 */
class InfantRatioRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return (array) $this->getAttribute('view');
    }
}
