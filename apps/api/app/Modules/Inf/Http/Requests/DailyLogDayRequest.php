<?php

namespace App\Modules\Inf\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/** REQ-INF/api.md §2: `GET /infant-daily-logs/day`. */
class DailyLogDayRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'group' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
