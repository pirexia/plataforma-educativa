<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `RN-CALIF-72`). Competencia de un catálogo. `template_key` y `template_version`
 * marcan su origen en la plantilla y son inmutables. ADR-035: `Full`. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperCompetency
 */
class Competency extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'competencies';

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
        'competency_catalog_id',
        'code',
        'name_translations',
        'position',
        'template_key',
        'template_version',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'name_translations' => 'array',
        'position' => 'integer',
        'template_version' => 'integer',
    ];

    /** @return BelongsTo<CompetencyCatalog, $this> */
    public function catalog(): BelongsTo
    {
        return $this->belongsTo(CompetencyCatalog::class, 'competency_catalog_id');
    }

    /** @return HasMany<CompetencyDescriptor, $this> */
    public function descriptors(): HasMany
    {
        return $this->hasMany(CompetencyDescriptor::class, 'competency_id')->orderBy('position')->orderBy('id');
    }
}
