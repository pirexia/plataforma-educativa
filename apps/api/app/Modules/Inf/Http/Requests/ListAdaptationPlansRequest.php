<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\Models\AdaptationPlan;

/** REQ-INF/api.md §4, listado: `academic_year` obligatorio; `group`, `student` y `status` opcionales; paginado por página. */
class ListAdaptationPlansRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'group' => ['sometimes', 'string'],
            'student' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:'.AdaptationPlan::STATUS_DRAFT.','.AdaptationPlan::STATUS_PUBLISHED],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array{group: ?string, student: ?string, status: ?string} */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? (string) $this->query($key) : null;

        return ['group' => $value('group'), 'student' => $value('student'), 'status' => $value('status')];
    }
}
