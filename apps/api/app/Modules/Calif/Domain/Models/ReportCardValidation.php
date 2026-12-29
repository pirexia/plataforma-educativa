<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\AppendOnlyModel;

/**
 * REQ-CALIF/boletines-1.17-b.md §5 (1.17-b1, `REQ-CALIF-002`): evidencia de la validación de un boletín. ADR-035 y
 * `ADR-082 §4.10`: `Selective`; IP, agente de usuario y huellas no se copian a los cambios de `audit_logs`. Recurso
 * `boletin` de AR-10.
 *
 * @mixin IdeHelperReportCardValidation
 */
class ReportCardValidation extends AppendOnlyModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'report_card_validations';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [
        'academic_year_id',
        'report_card_id',
        'acting_as',
        'level',
        'statement_version',
        'locale',
        'identification_method',
        'reauthenticated',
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
        'public_id',
        'academic_year_id',
        'report_card_id',
        'user_id',
        'person_id',
        'acting_as',
        'sha256',
        'level',
        'statement_version',
        'locale',
        'identification_method',
        'reauthenticated',
        'ip_address',
        'user_agent',
        'request_id',
        'evidence_sha256',
        'occurred_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'reauthenticated' => 'boolean',
        'occurred_at' => 'datetime',
    ];
}
