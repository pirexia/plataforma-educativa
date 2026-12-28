<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.8, §5 (1.18-c). Observación de un área. ADR-035 `Selective`: el área, nunca el texto. Se alcanza por
 * su informe. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperDevelopmentReportAreaNote
 */
class DevelopmentReportAreaNote extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_development_report_area_notes';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['area'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'report_id',
        'area',
        'observation',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'report_id' => 'integer',
    ];
}
