<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.8, §5 (1.18-c). Valoración de un indicador. ADR-035 `Selective`: el indicador, nunca el valor.
 *
 * Se alcanza por su informe. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperDevelopmentReportRating
 */
class DevelopmentReportRating extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_development_report_ratings';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['indicator_id'];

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
        'indicator_id',
        'scale_value_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'report_id' => 'integer',
        'indicator_id' => 'integer',
        'scale_value_id' => 'integer',
    ];
}
