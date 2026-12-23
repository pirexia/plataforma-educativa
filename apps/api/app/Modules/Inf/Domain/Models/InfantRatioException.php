<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\AppendOnlyModel;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;

/**
 * REQ-INF/datos.md §1.4, §5 (1.18-a2, `REQ-INF-001`, `RN-INF-07`). Excepción de ratio, **solo anexar**: `concesion`,
 * `consumo` o `anulacion`. ADR-035 `Selective`: se registra el tipo y el grupo; la justificación (texto libre que puede
 * citar a un menor) y la matrícula no entran en `audit_logs` (`funcional.md §13.2.2`, punto 9). Escrituras por instancia.
 *
 * @mixin IdeHelperInfantRatioException
 */
class InfantRatioException extends AppendOnlyModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    public const KIND_GRANT = 'concesion';

    public const KIND_CONSUMPTION = 'consumo';

    public const KIND_CANCELLATION = 'anulacion';

    protected $table = 'infant_ratio_exceptions';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['kind', 'group_id'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    /**
     * El `consumo` o la `anulacion` de una concesión (como mucho uno: único parcial sobre `grant_id`).
     *
     * @return HasOne<InfantRatioException, $this>
     */
    public function outcome(): HasOne
    {
        return $this->hasOne(self::class, 'grant_id');
    }

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'group_id',
        'kind',
        'grant_id',
        'enrollment_id',
        'justification',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'group_id' => 'integer',
        'grant_id' => 'integer',
        'enrollment_id' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (self $model): void {
            $model->created_at ??= Date::now();
            $model->created_by ??= AuditActor::resolveUserId();
        });
    }
}
