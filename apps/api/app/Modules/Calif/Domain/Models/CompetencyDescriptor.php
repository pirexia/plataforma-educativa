<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `OPEN-CALIF-37`). Descriptor de una competencia; guía, no se evalúa.
 * ADR-035: `Full` (un texto de más de 256 caracteres queda en el rastro como `oversized`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperCompetencyDescriptor
 */
class CompetencyDescriptor extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'competency_descriptors';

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
        'competency_id',
        'code',
        'description_translations',
        'position',
        'template_key',
        'template_version',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'description_translations' => 'array',
        'position' => 'integer',
        'template_version' => 'integer',
    ];

    /** @return BelongsTo<Competency, $this> */
    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
