<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\AppendOnlyModel;

/**
 * REQ-CALIF/datos.md §1.7, §4 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-07`, `-25`). Registro de solo anexar de una transición
 * de una evaluación de grupo. ADR-035: `Selective`; el motivo (`reason`, texto libre) **no** llega a `audit_logs`
 * (funcional.md §14.2 P10). Recurso `evaluacion` de AR-10. Lo escribe el servicio de transiciones (1.16-b T2).
 *
 * @mixin IdeHelperGroupEvaluationTransition
 */
class GroupEvaluationTransition extends AppendOnlyModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'group_evaluation_transitions';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [
        'academic_year_id',
        'group_evaluation_id',
        'kind',
        'missing_grades',
        'occurred_at',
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
        'kind',
        'reason',
        'missing_grades',
        'occurred_at',
        'actor_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'occurred_at' => 'datetime',
        'missing_grades' => 'integer',
    ];
}
