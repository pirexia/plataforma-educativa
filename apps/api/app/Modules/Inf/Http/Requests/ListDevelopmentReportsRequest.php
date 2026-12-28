<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\Models\DevelopmentReport;
use Illuminate\Validation\Rule;

/** REQ-INF/api.md §3.2, listado: `academic_year` obligatorio; el resto de filtros opcionales; paginado por página. */
class ListDevelopmentReportsRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'group' => ['sometimes', 'string'],
            'student' => ['sometimes', 'string'],
            'period' => ['sometimes', 'string'],
            'kind' => ['sometimes', Rule::in(DevelopmentReport::KINDS)],
            'status' => ['sometimes', Rule::in(DevelopmentReport::STATUSES)],
            'include_superseded' => ['sometimes', 'in:true,false,0,1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array{group: ?string, student: ?string, period: ?string, kind: ?string, status: ?string, include_superseded: bool} */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? (string) $this->query($key) : null;

        return [
            'group' => $value('group'), 'student' => $value('student'), 'period' => $value('period'), 'kind' => $value('kind'),
            'status' => $value('status'), 'include_superseded' => $this->boolean('include_superseded'),
        ];
    }
}
