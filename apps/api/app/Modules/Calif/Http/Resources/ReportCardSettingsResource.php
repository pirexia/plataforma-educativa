<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Calif\Application\ReportCardSettingsService;
use App\Modules\Calif\Domain\Models\ReportCardSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/api.md §4 (1.17-a). Un centro sin ajustes guardados responde igual, con el pie vacío.
 *
 * @property ReportCardSettings|null $resource
 */
class ReportCardSettingsResource extends JsonResource
{
    use ResolvesCalif;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $footer = ReportCardSettingsService::footerOf($this->resource) ?: null;

        return [
            'footer' => $footer === null ? null : $this->resolvedName($footer),
            'footer_translations' => (object) ($footer ?? []),
            'tutor_validation_required' => (bool) $this->resource?->tutor_validation_required,
            'updated_at' => $this->resource?->updated_at,
        ];
    }
}
