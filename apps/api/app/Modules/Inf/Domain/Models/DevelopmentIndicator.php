<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-INF/datos.md §1.8, §5 (1.18-c, `REQ-INF-002`). Indicador de desarrollo. ADR-035 `Full`: catálogo del centro, sin datos
 * personales. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperDevelopmentIndicator
 */
class DevelopmentIndicator extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    /** `RN-INF-41`, en el orden del documento. */
    public const AREAS = ['armonia', 'entorno', 'comunicacion'];

    protected $table = 'infant_development_indicators';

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
        'area',
        'age_band',
        'text_translations',
        'position',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'text_translations' => 'array',
        'position' => 'integer',
    ];
}
