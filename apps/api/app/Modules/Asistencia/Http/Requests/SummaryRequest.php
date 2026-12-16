<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 8, `GET /attendance-summary`: `group` (`public_id`), `from` y `to` (fechas). Los tres son
 * obligatorios; los exige el servicio (`422 required`) **después** de nada que dependa de datos del centro.
 */
class SummaryRequest extends ApiFormRequest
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
            'group' => ['sometimes', 'string', 'max:64'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array{group: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $get = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return ['group' => $get('group'), 'from' => $get('from'), 'to' => $get('to')];
    }
}
