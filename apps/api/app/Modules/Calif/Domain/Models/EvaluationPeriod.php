<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/datos.md §1.1, §4 (1.16-a, `REQ-CALIF-001`). Período de evaluación de una etapa. ADR-035: `Full`, sin datos
 * personales. Escrituras por instancia, nunca masivas (AR-15).
 *
 * @mixin IdeHelperEvaluationPeriod
 */
class EvaluationPeriod extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'evaluation_periods';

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
        'education_level_id',
        'kind',
        'academic_period_id',
        'name_translations',
        'position',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'name_translations' => 'array',
        'position' => 'integer',
    ];
}
