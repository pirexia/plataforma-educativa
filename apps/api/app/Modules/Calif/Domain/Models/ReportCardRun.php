<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/datos.md §1.9, §4 (1.17-a, `REQ-CALIF-002`). Emisión de boletines de una evaluación de grupo. ADR-035:
 * `Full`. Toda consulta pasa por los ficheros sancionados de AR-10 (recurso `boletin`). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperReportCardRun
 */
class ReportCardRun extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'report_card_runs';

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
        'group_evaluation_id',
        'status',
        'total',
        'generated',
        'failed',
        'batch_id',
        'requested_by',
        'finished_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'total' => 'integer',
        'generated' => 'integer',
        'failed' => 'integer',
        'finished_at' => 'datetime',
    ];
}
