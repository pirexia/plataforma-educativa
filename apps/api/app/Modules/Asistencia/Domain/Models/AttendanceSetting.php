<?php

namespace App\Modules\Asistencia\Domain\Models;

use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Database\Factories\Asistencia\AttendanceSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * REQ-ACAD/asistencia.md §5.3, §5.6 (1.13-b T1, `REQ-ACAD-003`, `RN-ACAD-190`). Ajustes de asistencia del centro: una fila
 * por centro con el umbral de faltas sin justificar (`NULL` = sin alertas). No es del curso académico (sin
 * `academic_year_id`) ni tiene ámbito de actor: solo `todos` (`configuracion_asistencia.*`), así que no está en el mapa de
 * `AR-10`.
 *
 * ADR-035: `Full` (un entero del centro; ningún identificador personal, §5.6). Escrituras por instancia (AR-15).
 *
 * @mixin IdeHelperAttendanceSetting
 */
class AttendanceSetting extends TenantModel implements Auditable
{
    use HasAuditableAttributes;

    /** @use HasFactory<AttendanceSettingFactory> */
    use HasFactory;

    use HasPublicId;
    use RecordsAuditTrail;

    protected $table = 'attendance_settings';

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
        'unjustified_absence_threshold',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'unjustified_absence_threshold' => 'integer',
    ];

    protected static function newFactory(): AttendanceSettingFactory
    {
        return AttendanceSettingFactory::new();
    }
}
