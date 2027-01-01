<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/datos.md §1.8, §4 (1.17-a, `REQ-CALIF-002`). Ajustes del boletín: una fila viva por centro. ADR-035: `Full`
 * (contenido del centro, sin datos personales). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperReportCardSettings
 */
class ReportCardSettings extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'report_card_settings';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Full;
    }

    /** @var list<string> */
    protected $fillable = ['footer_translations', 'tutor_validation_required'];

    /** @var array<string, string> */
    protected $casts = ['footer_translations' => 'array', 'tutor_validation_required' => 'boolean'];
}
