<?php

namespace App\Modules\Inf\Http\Requests;

/** REQ-INF/api.md §1.4: `date` opcional (`AAAA-MM-DD`). */
class RatioStatusRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + ['date' => ['sometimes', 'date_format:Y-m-d']];
    }

    public function requestedDate(): ?string
    {
        $value = $this->query('date');

        return is_string($value) ? $value : null;
    }
}
