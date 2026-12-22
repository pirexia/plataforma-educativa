<?php

namespace App\Modules\Calif\Http\Requests;

use Illuminate\Validation\Rule;

/** REQ-CALIF/api.md §2, `GET /group-evaluations`. */
class IndexGroupEvaluationsRequest extends CalifIndexRequest
{
    public const SORTS = ['created_at', '-created_at'];

    protected const FILTERS = ['evaluation_period', 'group', 'status'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return parent::rules() + ['published' => ['sometimes', Rule::in(['true', 'false'])]];
    }

    public function published(): ?bool
    {
        $value = $this->query('published');

        return $value === null ? null : $value === 'true';
    }
}
