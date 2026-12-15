<?php

namespace App\Modules\Asistencia\Domain\Models;

use App\Modules\Asistencia\Domain\Casts\BigintArray;
use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Database\Factories\Asistencia\AttendanceRollFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * REQ-ACAD/asistencia.md §5.1, §5.6 (1.13-a2, `REQ-ACAD-003`). Pase de lista: (grupo, fecha, sesión opcional).
 *
 * ADR-035: `Full` (ids, fecha, versión e instantes; ningún identificador personal, §5.6). Escrituras por instancia,
 * nunca masivas (AR-15). Los demás módulos no usan este modelo (AR-01) y toda consulta pasa por el servicio sancionado
 * y `ScopedQuery` (AR-10, recurso `asistencia`).
 *
 * @mixin IdeHelperAttendanceRoll
 */
class AttendanceRoll extends TenantModel implements Auditable
{
    use HasAuditableAttributes;

    /** @use HasFactory<AttendanceRollFactory> */
    use HasFactory;

    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'attendance_rolls';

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
        'group_id',
        'roll_date',
        'timetable_session_id',
        'subject_id',
        'version',
        'taken_by',
        'recorded_at',
        'roster_enrollment_ids',
        'roster_size',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'roll_date' => 'date:Y-m-d',
        'recorded_at' => 'datetime',
        'version' => 'integer',
        'roster_size' => 'integer',
        'roster_enrollment_ids' => BigintArray::class,
    ];

    protected static function newFactory(): AttendanceRollFactory
    {
        return AttendanceRollFactory::new();
    }
}
