<?php

namespace App\Modules\Backoffice\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Support\Tenancy\TenantStatus;

/**
 * `api.md §3.3`, `GET /tenants`: un parámetro conocido con valor inválido es `422`; uno desconocido se ignora (#933).
 */
class IndexTenantsRequest extends ApiFormRequest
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
        $statuses = implode('|', array_map(static fn (TenantStatus $status): string => $status->value, TenantStatus::cases()));

        return [
            'status' => ['sometimes', 'bail', 'string', "regex:/^(?:{$statuses})(?:,(?:{$statuses}))*$/D"],
            'q' => ['sometimes', 'string'],
            'module_code' => ['sometimes', 'string'],
            'grace_expired' => ['sometimes', 'in:true,false,1,0'],
            'provisioning' => ['sometimes', 'in:en_curso,fallido'],
            'sort' => ['sometimes', 'in:name,-name,created_at,-created_at,status,-status'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
