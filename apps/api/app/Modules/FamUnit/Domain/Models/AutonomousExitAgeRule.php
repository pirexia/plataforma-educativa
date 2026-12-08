<?php

namespace App\Modules\FamUnit\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-PRL/datos.md §8.10.2 (1.14c, `REQ-FAM-UNIT-005`). Edad mínima de salida autónoma de una etapa del centro. Borrado lógico
 * (`INV-004`).
 *
 * ADR-035: `Selective` completo (no contiene datos personales). Escrituras por instancia, nunca masivas (AR-15). Los demás
 * módulos no usan este modelo (AR-01).
 *
 * @mixin IdeHelperAutonomousExitAgeRule
 */
class AutonomousExitAgeRule extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    /** Vocabulario de `education_levels.stage` sin `infantil` (`OPEN-PRL-06` A, [DERIVADA] P6). */
    public const STAGES = ['primaria', 'eso', 'bachillerato', 'fp', 'universidad'];

    protected $table = 'autonomous_exit_age_rules';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = ['public_id', 'stage', 'min_age_years'];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** @var list<string> */
    protected $fillable = ['stage', 'min_age_years'];

    protected function casts(): array
    {
        return ['min_age_years' => 'integer'];
    }
}
