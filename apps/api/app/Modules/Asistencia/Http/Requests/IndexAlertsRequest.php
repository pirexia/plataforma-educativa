<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 13, `GET /attendance-alerts`: `academic_year` (obligatorio; lo exige el servicio), `status`
 * (`abierta` o `atendida`), `group` (`public_id`) y paginación por página (`per_page` defecto 25, máximo 100).
 */
class IndexAlertsRequest extends ApiFormRequest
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
            'status' => ['sometimes', 'string', 'max:16'],
            'group' => ['sometimes', 'string', 'max:64'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{academic_year: ?string, status: ?string, group: ?string}
     */
    public function filters(): array
    {
        $get = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return ['academic_year' => $get('academic_year'), 'status' => $get('status'), 'group' => $get('group')];
    }
}
