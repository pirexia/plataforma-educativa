<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-CALIF/competencias-1.16-c.md §7, §10 (1.16-c1): competencia con sus descriptores. `name_locale` y
 * `description_locale` dicen de qué idioma sale el texto cuando viene de la reserva (`ADR-062 §5.3`).
 *
 * @mixin Competency
 */
class CompetencyResource extends JsonResource
{
    use ResolvesCalif;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'code' => $this->code,
            ...$this->resolvedText('name', $this->name_translations),
            'name_translations' => $this->name_translations,
            'position' => $this->position,
            'template_key' => $this->template_key,
            'template_version' => $this->template_version,
            'descriptors' => $this->descriptors->map(fn (CompetencyDescriptor $d): array => [
                'public_id' => $d->public_id,
                'code' => $d->code,
                ...$this->resolvedText('description', $d->description_translations),
                'description_translations' => $d->description_translations,
                'position' => $d->position,
                'template_key' => $d->template_key,
                'template_version' => $d->template_version,
            ])->values()->all(),
        ];
    }
}
