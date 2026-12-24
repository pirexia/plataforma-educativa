<?php

namespace App\Modules\Backoffice\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Backoffice\Domain\AdminActionLogAction;
use Illuminate\Validation\Rule;

/**
 * `api.md §2.9`, `§3.3`, `GET /admin-action-logs`: un filtro conocido con
 * valor inválido es `422`, nunca un `500` del motor. El actor y el centro
 * se piden por `public_id` (ADR-029, `OPEN-BO-UI-06` A); las filas de un
 * actor o centro dado de baja siguen siendo filtrables.
 */
class IndexAdminActionLogsRequest extends ApiFormRequest
{
    private const DATE_FORMATS = 'Y-m-d,Y-m-d\TH:i:s,Y-m-d\TH:i:sP,Y-m-d\TH:i:sp,Y-m-d\TH:i:s.uP,Y-m-d\TH:i:s.vp';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $actions = implode('|', array_map(
            static fn (AdminActionLogAction $action): string => preg_quote($action->value, '/'),
            AdminActionLogAction::cases(),
        ));

        return [
            'action' => ['sometimes', 'bail', 'string', "regex:/^(?:{$actions})(?:,(?:{$actions}))*$/D"],
            'actor_platform_admin_id' => ['sometimes', 'bail', 'string', 'ulid', Rule::exists('pgsql_platform.platform_admins', 'public_id')],
            'affected_tenant_id' => ['sometimes', 'bail', 'string', 'ulid', Rule::exists('pgsql_platform.tenants', 'public_id')],
            'occurred_at_from' => ['sometimes', 'bail', 'string', 'date_format:'.self::DATE_FORMATS, 'after_or_equal:1970-01-01'],
            'occurred_at_to' => ['sometimes', 'bail', 'string', 'date_format:'.self::DATE_FORMATS, 'after_or_equal:1970-01-01'],
            'cursor' => ['sometimes', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ];
    }
}
