<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.6, §5 (1.18-a2, `REQ-INF-001`, `RN-INF-10`). Autorización administrativa del ciclo; el estado se
 * calcula (`AuthorizationState`), no se guarda. ADR-035 `Full` salvo `notes` (texto libre). Borrado lógico.
 *
 * @mixin IdeHelperInfantCycleAuthorization
 */
class InfantCycleAuthorization extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_cycle_authorizations';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = ['notes'];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Full;
    }

    /** @var list<string> */
    protected $fillable = [
        'reference',
        'issuing_body',
        'valid_from',
        'valid_until',
        'notes',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'valid_from' => 'date',
        'valid_until' => 'date',
    ];
}
