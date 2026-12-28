<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.7, §5 (1.18-b, `REQ-INF-003`). Anotación de un parte. ADR-035 `Selective`: solo se registra el tipo;
 * **los valores de cuidado de un menor no entran en `audit_logs`**. Su alcance es el del parte. Escrituras por instancia.
 *
 * @mixin IdeHelperDailyLogEntry
 */
class DailyLogEntry extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    public const KINDS = ['comida', 'descanso', 'higiene', 'hito', 'reposicion'];

    public const MEAL_SERVICES = ['desayuno', 'media_manana', 'comida', 'merienda'];

    public const MEAL_AMOUNTS = ['nada', 'poco', 'mitad', 'casi_todo', 'todo'];

    public const SLEEP_QUALITIES = ['bueno', 'regular', 'malo'];

    public const HYGIENE_KINDS = ['panal', 'deposicion', 'control_esfinteres'];

    public const SUPPLY_ITEMS = ['panales', 'ropa_cambio', 'otro'];

    protected $table = 'infant_daily_log_entries';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['kind'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'daily_log_id',
        'kind',
        'occurred_at',
        'meal_service',
        'meal_amount',
        'sleep_minutes',
        'sleep_quality',
        'hygiene_kind',
        'supply_item',
        'detail',
        'client_ref',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'daily_log_id' => 'integer',
        'sleep_minutes' => 'integer',
    ];
}
