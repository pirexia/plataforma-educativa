<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\AgeBand;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use Illuminate\Validation\Rule;

/** REQ-INF/api.md §3.1, listado: `academic_year` obligatorio; `age_band` y `area` opcionales. */
class ListDevelopmentIndicatorsRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'age_band' => ['sometimes', Rule::enum(AgeBand::class)],
            'area' => ['sometimes', Rule::in(DevelopmentIndicator::AREAS)],
            'all_locales' => ['sometimes', 'in:true,false,0,1'],
        ];
    }

    public function ageBandFilter(): ?string
    {
        return $this->filled('age_band') ? (string) $this->query('age_band') : null;
    }

    public function areaFilter(): ?string
    {
        return $this->filled('area') ? (string) $this->query('area') : null;
    }
}
