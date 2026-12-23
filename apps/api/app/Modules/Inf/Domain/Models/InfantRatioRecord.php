<?php

namespace App\Modules\Inf\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\AppendOnlyModel;
use Illuminate\Support\Facades\Date;

/**
 * REQ-INF/datos.md §1.5, §5 (1.18-a2, `REQ-INF-001`, `RN-INF-09`). Registro diario de ratio, **solo anexar**. ADR-035
 * `Selective`: solo los recuentos. Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperInfantRatioRecord
 */
class InfantRatioRecord extends AppendOnlyModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'infant_ratio_records';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['active_enrollments', 'max_allowed', 'exception_places', 'exceeded'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'group_id',
        'record_date',
        'age_band',
        'active_enrollments',
        'max_allowed',
        'exception_places',
        'exceeded',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'academic_year_id' => 'integer',
        'group_id' => 'integer',
        'record_date' => 'date',
        'active_enrollments' => 'integer',
        'max_allowed' => 'integer',
        'exception_places' => 'integer',
        'exceeded' => 'boolean',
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
