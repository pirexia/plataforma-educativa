<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 7, `GET /attendance-marks`: `enrollment` (`public_id`; obligatorio, lo exige el servicio:
 * `422 required`), `from` y `to` (fechas) y paginación por página (`per_page` defecto 25, máximo 100).
 */
class IndexMarksRequest extends ApiFormRequest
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
            'enrollment' => ['sometimes', 'string', 'max:64'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{enrollment: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $get = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return ['enrollment' => $get('enrollment'), 'from' => $get('from'), 'to' => $get('to')];
    }
}
