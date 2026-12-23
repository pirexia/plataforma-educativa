<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * REQ-CALIF/datos.md §1.6, §4 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-42`). Nota de un menor en un elemento. ADR-035: `Full`.
 * Hereda el alcance de su elemento. El valor es una cadena decimal, nunca `float`. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperComponentGrade
 */
class ComponentGrade extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'component_grades';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Full;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'grading_component_id',
        'enrollment_id',
        'numeric_value',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'numeric_value' => 'decimal:2',
    ];

    /** @return BelongsTo<GradingComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(GradingComponent::class, 'grading_component_id');
    }
}
