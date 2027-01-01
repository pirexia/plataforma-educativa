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
 * REQ-CALIF/datos.md §1.10, §4 (1.17-a, `REQ-CALIF-002`, `RN-CALIF-55`). Boletín de una matrícula en un idioma.
 * ADR-035: `Selective`, **sin** el valor de `object_key`, que tampoco sale en la API. Toda consulta pasa por los ficheros
 * sancionados de AR-10 (recurso `boletin`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperReportCard
 */
class ReportCard extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'report_cards';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [
        'academic_year_id',
        'report_card_run_id',
        'group_evaluation_id',
        'enrollment_id',
        'locale',
        'status',
        'validation_required',
        'sha256',
        'size_bytes',
        'page_count',
        'generated_at',
        'failure_code',
        'deleted_at',
    ];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = ['object_key'];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = [
        'academic_year_id',
        'report_card_run_id',
        'group_evaluation_id',
        'enrollment_id',
        'locale',
        'status',
        'validation_required',
        'object_key',
        'sha256',
        'size_bytes',
        'page_count',
        'generated_at',
        'failure_code',
    ];

    /** @var list<string> */
    protected $hidden = ['object_key'];

    /** @var array<string, string> */
    protected $casts = [
        'validation_required' => 'boolean',
        'size_bytes' => 'integer',
        'page_count' => 'integer',
        'generated_at' => 'datetime',
    ];

    /** @return HasMany<ReportCardValidation, $this> */
    public function validations(): HasMany
    {
        return $this->hasMany(ReportCardValidation::class, 'report_card_id');
    }
}
