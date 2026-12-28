<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * REQ-INF/datos.md §1.9, §5 (1.18-d, `REQ-INF-004`). Plan de adaptación. ADR-035 `Selective`: se registran estado y
 * publicación; las notas, la persona y la matrícula no entran en `audit_logs`. Escrituras por instancia (AR-15). Recurso
 * `adaptacion_infantil`, con ámbito: solo lo consultan los ficheros sancionados de `AR-10`.
 *
 * @mixin IdeHelperAdaptationPlan
 */
class AdaptationPlan extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    public const STATUS_DRAFT = 'borrador';

    public const STATUS_PUBLISHED = 'publicado';

    protected $table = 'infant_adaptation_plans';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['status', 'published_at'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'enrollment_id',
        'group_id',
        'student_person_id',
        'status',
        'published_at',
        'published_by',
        'notes',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'enrollment_id' => 'integer',
        'group_id' => 'integer',
        'student_person_id' => 'integer',
        'published_at' => 'datetime',
        'published_by' => 'integer',
    ];

    /** @return HasMany<AdaptationPlanDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(AdaptationPlanDay::class, 'plan_id');
    }
}
