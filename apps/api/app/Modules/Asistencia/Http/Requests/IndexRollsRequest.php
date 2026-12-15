<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 2, `GET /attendance-rolls`: `academic_year` (obligatorio; lo exige y valida el
 * servicio: `422 required` o `404`), `group`, `timetable_session` (`public_id`), `from` y `to` (fechas) y paginación por
 * página (`per_page` defecto 25, máximo 100). Un parámetro desconocido se ignora (`ADR-038 §5.2`).
 */
class IndexRollsRequest extends ApiFormRequest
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
            'academic_year' => ['sometimes', 'string', 'max:64'],
            'group' => ['sometimes', 'string', 'max:64'],
            'timetable_session' => ['sometimes', 'string', 'max:64'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{academic_year: ?string, group: ?string, timetable_session: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $get = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return [
            'academic_year' => $get('academic_year'),
            'group' => $get('group'),
            'timetable_session' => $get('timetable_session'),
            'from' => $get('from'),
            'to' => $get('to'),
        ];
    }
}
