<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.3, §5 (1.18-a1, `REQ-INF-001`). Regla de ratio por tramo y curso. ADR-035: `Full`, sin datos
 * personales. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperInfantRatioRule
 */
class InfantRatioRule extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_ratio_rules';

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
        'age_band',
        'max_students_per_group',
        'legal_reference',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'max_students_per_group' => 'integer',
    ];
}
