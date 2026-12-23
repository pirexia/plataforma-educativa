<?php

namespace App\Modules\Inf\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/** REQ-INF/api.md §1: `academic_year` (`public_id`) obligatorio en los listados de configuración. */
class ListByYearRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['academic_year' => ['required', 'string', 'ulid']];
    }

    public function academicYear(): string
    {
        return (string) $this->query('academic_year');
    }
}
