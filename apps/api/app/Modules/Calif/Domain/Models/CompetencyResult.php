<?php

namespace App\Modules\Calif\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c2, `REQ-CALIF-001`). Valoración por competencia de un menor. ADR-035:
 * `Full` (sin texto libre sobre el alumno). Toda consulta pasa por los ficheros sancionados de AR-10 (recurso
 * `evaluacion_competencias`). Escrituras por instancia (AR-15).
 *
 * @property int $id
 * @property string $public_id
 * @property int $academic_year_id
 * @property int $group_evaluation_id
 * @property int $enrollment_id
 * @property int $competency_id
 * @property int $grading_scale_id
 * @property int $scale_value_id
 */
class CompetencyResult extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'competency_results';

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
        'enrollment_id',
        'competency_id',
        'grading_scale_id',
        'scale_value_id',
    ];
}
