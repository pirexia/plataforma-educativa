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
 * REQ-INF/datos.md §1.7, §5 (1.18-b, `REQ-INF-003`). Parte diario. ADR-035 `Selective`: se registran fecha, estado y
 * publicación; el ánimo, las observaciones, la persona y la matrícula no entran en `audit_logs`. Escrituras por instancia
 * (AR-15). Recurso `agenda_infantil`, con ámbito: solo lo consultan los ficheros sancionados de `AR-10`.
 *
 * @mixin IdeHelperDailyLog
 */
class DailyLog extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    public const STATUS_DRAFT = 'borrador';

    public const STATUS_PUBLISHED = 'publicado';

    public const MOODS = ['contento', 'tranquilo', 'inquieto', 'triste'];

    protected $table = 'infant_daily_logs';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['log_date', 'status', 'published_at'];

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
        'log_date',
        'mood',
        'day_notes',
        'status',
        'published_at',
        'published_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'enrollment_id' => 'integer',
        'group_id' => 'integer',
        'student_person_id' => 'integer',
        'log_date' => 'date:Y-m-d',
        'published_at' => 'datetime',
        'published_by' => 'integer',
    ];

    /** @return HasMany<DailyLogEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(DailyLogEntry::class, 'daily_log_id');
    }
}
