<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.9, §5 (1.18-d, `REQ-INF-004`). Día de un plan. ADR-035 `Selective`: fecha y horas; **la evolución de
 * un menor no entra en `audit_logs`**. Su alcance es el del plan. Escrituras por instancia.
 *
 * @mixin IdeHelperAdaptationPlanDay
 */
class AdaptationPlanDay extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_adaptation_plan_days';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['plan_date', 'planned_entry', 'planned_exit', 'evolution_recorded_at'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'plan_id',
        'plan_date',
        'planned_entry',
        'planned_exit',
        'evolution',
        'evolution_recorded_at',
        'evolution_recorded_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'plan_id' => 'integer',
        'plan_date' => 'date:Y-m-d',
        'evolution_recorded_at' => 'datetime',
        'evolution_recorded_by' => 'integer',
    ];
}
