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
 * REQ-CALIF/datos.md §1.5, §4 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-40`). Elemento ponderado de una clase. ADR-035: `Full`.
 * Toda consulta pasa por los ficheros sancionados de AR-10 (recurso `calificacion`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperGradingComponent
 */
class GradingComponent extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'grading_components';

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
        'group_evaluation_id',
        'subject_id',
        'name',
        'weight',
        'position',
        'grading_scale_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'weight' => 'integer',
        'position' => 'integer',
    ];

    /** @return BelongsTo<GroupEvaluation, $this> */
    public function groupEvaluation(): BelongsTo
    {
        return $this->belongsTo(GroupEvaluation::class, 'group_evaluation_id');
    }
}
