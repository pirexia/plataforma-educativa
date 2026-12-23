<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\AgeBand;
use Illuminate\Validation\Rule;

/** REQ-INF/api.md §1.2: filtro opcional `age_band`. */
class ListInfantGroupsRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + ['age_band' => ['sometimes', Rule::enum(AgeBand::class)]];
    }

    public function ageBand(): ?string
    {
        $value = $this->query('age_band');

        return is_string($value) ? $value : null;
    }
}
