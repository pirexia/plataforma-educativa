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
 * REQ-CALIF/datos.md §1.4, §4 (1.16-a, `REQ-CALIF-001`). Calificación de un menor. ADR-035: `Selective`; se registra el
 * valor y **no** el comentario (texto libre, `RN-CALIF-07`). El valor numérico se trata como cadena decimal, nunca
 * `float`. Toda consulta pasa por los ficheros sancionados de AR-10 (recurso `calificacion`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperGrade
 */
class Grade extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'grades';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [
        'academic_year_id',
        'group_evaluation_id',
        'enrollment_id',
        'subject_id',
        'grading_scale_id',
        'numeric_value',
        'scale_value_id',
        'deleted_at',
    ];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'group_evaluation_id',
        'enrollment_id',
        'subject_id',
        'grading_scale_id',
        'numeric_value',
        'scale_value_id',
        'comment',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'numeric_value' => 'decimal:2',
    ];

    /** @return BelongsTo<GroupEvaluation, $this> */
    public function groupEvaluation(): BelongsTo
    {
        return $this->belongsTo(GroupEvaluation::class, 'group_evaluation_id');
    }
}
