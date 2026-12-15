<?php

namespace App\Modules\Asistencia\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Database\Factories\Asistencia\AttendanceMarkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * REQ-ACAD/asistencia.md §5.2, §5.6 (1.13-a2, `REQ-ACAD-003`). Marca de un pase: `falta` o `retraso` de una matrícula
 * (solo excepciones, `RN-ACAD-166`). Hereda el alcance de su pase (`RN-ACAD-180`).
 *
 * ADR-035: `Full` (tipo, ids e instantes; sin nombre, documento ni texto libre, §5.6). Escrituras por instancia, nunca
 * masivas (AR-15). Toda consulta pasa por el servicio sancionado y `ScopedQuery` (AR-10).
 *
 * @mixin IdeHelperAttendanceMark
 */
class AttendanceMark extends TenantModel implements Auditable
{
    use HasAuditableAttributes;

    /** @use HasFactory<AttendanceMarkFactory> */
    use HasFactory;

    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'attendance_marks';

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
        'roll_id',
        'enrollment_id',
        'mark_type',
        'justified_at',
        'justified_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'justified_at' => 'datetime',
    ];

    protected static function newFactory(): AttendanceMarkFactory
    {
        return AttendanceMarkFactory::new();
    }
}
