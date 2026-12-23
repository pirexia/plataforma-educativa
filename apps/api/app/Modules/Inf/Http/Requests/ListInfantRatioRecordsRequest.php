<?php

namespace App\Modules\Inf\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * REQ-INF/api.md §1.6: `academic_year` obligatorio; `group`, `from`, `to`, `exceeded` (`true`/`false`, `ADR-038 §5.2`) y
 * `sort` opcionales; paginado por página.
 */
class ListInfantRatioRecordsRequest extends ListByYearRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'group' => ['sometimes', 'string', 'ulid'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'exceeded' => ['sometimes', Rule::in(['true', 'false'])],
            'sort' => ['sometimes', Rule::in(['record_date', '-record_date'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function descending(): bool
    {
        return $this->query('sort') !== 'record_date';
    }

    /**
     * @return array{group: ?string, from: ?string, to: ?string, exceeded: ?bool}
     */
    public function filters(): array
    {
        $get = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;
        $exceeded = $get('exceeded');

        return [
            'group' => $get('group'),
            'from' => $get('from'),
            'to' => $get('to'),
            'exceeded' => $exceeded === null ? null : $exceeded === 'true',
        ];
    }
}
