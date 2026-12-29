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
 * REQ-INF/datos.md §1.8, §5 (1.18-c, `REQ-INF-002`). Informe de desarrollo. ADR-035 `Selective`: clase, versión, estado y
 * marcas de tiempo; comentario, motivo, persona, matrícula y autores no entran en `audit_logs`. Publicado o sustituido es
 * inmutable, también en el motor (`RN-INF-49`). Recurso `informe_desarrollo`, con ámbito: solo lo consultan los ficheros
 * sancionados de `AR-10`. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperDevelopmentReport
 */
class DevelopmentReport extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    public const STATUS_DRAFT = 'borrador';

    public const STATUS_PENDING = 'pendiente_validacion';

    public const STATUS_VALIDATED = 'validado';

    public const STATUS_PUBLISHED = 'publicado';

    public const STATUS_SUPERSEDED = 'sustituido';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PENDING, self::STATUS_VALIDATED, self::STATUS_PUBLISHED, self::STATUS_SUPERSEDED];

    public const KIND_PERIOD = 'periodo';

    public const KIND_FINAL = 'final_ciclo';

    public const KINDS = [self::KIND_PERIOD, self::KIND_FINAL];

    protected $table = 'infant_development_reports';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['kind', 'version', 'status', 'submitted_at', 'validated_at', 'published_at'];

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
        'academic_period_id',
        'kind',
        'grading_scale_id',
        'version',
        'supersedes_id',
        'status',
        'global_comment',
        'return_reason',
        'authored_by',
        'submitted_by',
        'validated_by',
        'published_by',
        'content_editor_ids',
        'submitted_at',
        'validated_at',
        'published_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'enrollment_id' => 'integer',
        'group_id' => 'integer',
        'student_person_id' => 'integer',
        'academic_period_id' => 'integer',
        'grading_scale_id' => 'integer',
        'version' => 'integer',
        'supersedes_id' => 'integer',
        'authored_by' => 'integer',
        'submitted_by' => 'integer',
        'validated_by' => 'integer',
        'published_by' => 'integer',
        'content_editor_ids' => 'array',
        'submitted_at' => 'datetime',
        'validated_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    /** `RN-INF-47`, #1149: quien lo redactó, lo envió o escribió su contenido no lo valida. */
    public function excludesFromValidation(int $userId): bool
    {
        return in_array($userId, [...array_map(intval(...), $this->content_editor_ids ?? []), (int) $this->authored_by, (int) $this->submitted_by], true);
    }

    /** @return HasMany<DevelopmentReportRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(DevelopmentReportRating::class, 'report_id');
    }

    /** @return HasMany<DevelopmentReportAreaNote, $this> */
    public function areaNotes(): HasMany
    {
        return $this->hasMany(DevelopmentReportAreaNote::class, 'report_id');
    }
}
