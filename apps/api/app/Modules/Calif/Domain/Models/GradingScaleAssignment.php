<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/datos.md §1.2, §4 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-15`). Escala por defecto de una etapa o propia de una
 * asignatura. ADR-035: `Full`, sin datos personales. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperGradingScaleAssignment
 */
class GradingScaleAssignment extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'grading_scale_assignments';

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
        'subject_id',
        'grading_scale_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'education_level_id' => 'integer',
        'subject_id' => 'integer',
        'grading_scale_id' => 'integer',
    ];
}
