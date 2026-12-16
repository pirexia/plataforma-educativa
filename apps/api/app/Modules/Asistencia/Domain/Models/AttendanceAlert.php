<?php

namespace App\Modules\Asistencia\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Database\Factories\Asistencia\AttendanceAlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * REQ-ACAD/asistencia.md §5.3, §5.6 (1.13-b T1, `REQ-ACAD-003`, `RN-ACAD-190`, `-192`). Alerta de faltas sin justificar de
 * una matrícula: una por (matrícula, recuento). Se ve con `asistencia.leer` de ámbito `todos` o `grupo` (por `group_id`, el
 * de la matrícula al crearse); no con `clase` ni `unidad_familiar` (`RN-ACAD-192`).
 *
 * ADR-035: `Full` (ids, recuentos, estado e instantes; sin nombre, documento ni texto libre, §5.6). Escrituras por
 * instancia (AR-15). Los demás módulos no usan este modelo (AR-01) y toda consulta pasa por el servicio sancionado y
 * `ScopedQuery` (AR-10, recurso `asistencia`).
 *
 * @mixin IdeHelperAttendanceAlert
 */
class AttendanceAlert extends TenantModel implements Auditable
{
    use HasAuditableAttributes;

    /** @use HasFactory<AttendanceAlertFactory> */
    use HasFactory;

    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'attendance_alerts';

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
        'enrollment_id',
        'group_id',
        'absence_count',
        'threshold',
        'status',
        'attended_by',
        'attended_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'absence_count' => 'integer',
        'threshold' => 'integer',
        'attended_at' => 'datetime',
    ];

    protected static function newFactory(): AttendanceAlertFactory
    {
        return AttendanceAlertFactory::new();
    }
}
