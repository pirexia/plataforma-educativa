<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `RN-CALIF-70`). Catálogo de competencias de una etapa. ADR-035: `Full`. Escrituras
 * por instancia (AR-15).
 *
 * @mixin IdeHelperCompetencyCatalog
 */
class CompetencyCatalog extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'competency_catalogs';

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
        'grading_scale_id',
    ];

    /** @return HasMany<Competency, $this> */
    public function competencies(): HasMany
    {
        return $this->hasMany(Competency::class, 'competency_catalog_id')->orderBy('position')->orderBy('id');
    }
}
