<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/datos.md §1.3, §4 (1.16-a, `REQ-CALIF-001`). Evaluación de un grupo en un período. ADR-035: `Full`. Toda
 * consulta pasa por los ficheros sancionados de AR-10 (recurso `evaluacion`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperGroupEvaluation
 */
class GroupEvaluation extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'group_evaluations';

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
        'evaluation_period_id',
        'group_id',
        'status',
        'closed_at',
        'closed_by',
        'published_at',
        'published_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'closed_at' => 'datetime',
        'published_at' => 'datetime',
    ];
}
