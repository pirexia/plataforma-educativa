<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/** REQ-ACAD/asistencia.md §6.1 endpoint 1, `GET /attendance/day-sheet`: `date` (opcional, por defecto hoy) y `group` (opcional). */
class DaySheetRequest extends ApiFormRequest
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
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'group' => ['sometimes', 'string', 'max:64'],
        ];
    }

    public function dateParam(): ?string
    {
        return is_string($this->query('date')) ? $this->query('date') : null;
    }

    public function groupParam(): ?string
    {
        return is_string($this->query('group')) ? $this->query('group') : null;
    }
}
