<?php

namespace App\Modules\Calif\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Calif\Http\Requests\Rules\PlainText;
use Illuminate\Validation\Rule;

/**
 * REQ-CALIF/api.md §1, §6: paginación por página (`per_page` 25, máximo 100), `sort` por lista blanca, curso académico
 * y filtros por `public_id` separados por comas. Un parámetro desconocido se ignora (`ADR-038 §5.2`).
 */
abstract class CalifIndexRequest extends ApiFormRequest
{
    public const SORTS = [];

    /** @var list<string> */
    protected const FILTERS = [];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'academic_year' => ['sometimes', 'string', new PlainText],
            'sort' => ['sometimes', Rule::in(static::SORTS)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];

        foreach (static::FILTERS as $filter) {
            $rules[$filter] = ['sometimes', 'string', new PlainText];
        }

        return $rules;
    }

    public function academicYear(): ?string
    {
        $value = $this->query('academic_year');

        return is_string($value) ? $value : null;
    }

    /** @return list<string> */
    public function list(string $name): array
    {
        $raw = $this->query($name);

        return is_string($raw)
            ? array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $v): bool => $v !== ''))
            : [];
    }
}
