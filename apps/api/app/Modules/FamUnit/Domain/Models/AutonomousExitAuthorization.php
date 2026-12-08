<?php

namespace App\Modules\FamUnit\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * REQ-PRL/datos.md §8.10.1 (1.14c, `REQ-FAM-UNIT-005`). Autorización de salida autónoma de un alumno: dato de la lista maestra
 * (`ADR-032`, `RN-PRL-20`). La retirada cambia su estado y no borra la fila (`RN-PRL-23`): es evidencia.
 *
 * ADR-035: `Selective`. Se registran códigos, fechas e ids; `withdrawal_notes` (texto libre) se redacta (`RN-PRL-31`).
 * Escrituras por instancia, nunca masivas (AR-15). Los demás módulos no usan este modelo (AR-01): consultan
 * `AuthorizedPickupList`.
 *
 * @mixin IdeHelperAutonomousExitAuthorization
 */
class AutonomousExitAuthorization extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use HasPublicId;
    use RecordsAuditTrail;

    /** El canal de familias llega con `1.22` y amplía el `CHECK` con su especificación. */
    public const CHANNELS = ['presencial'];

    protected $table = 'autonomous_exit_authorizations';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [
        'student_person_id', 'guardian_student_link_id', 'terms_version_id', 'channel', 'valid_from', 'valid_until',
        'recorded_by', 'withdrawn_at', 'withdrawn_by',
    ];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Selective;
    }

    /** Nada es asignable en masa: el servicio rellena la autorización por instancia (AR-15). */
    protected $guarded = ['*'];

    /** @return BelongsTo<TermsVersion, $this> */
    public function termsVersion(): BelongsTo
    {
        return $this->belongsTo(TermsVersion::class, 'terms_version_id');
    }

    protected function casts(): array
    {
        return [
            'valid_from' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'withdrawn_at' => 'datetime',
        ];
    }
}
