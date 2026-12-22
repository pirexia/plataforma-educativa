<?php

namespace App\Modules\Asistencia\Application;

use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Support\Audit\AuditRecorder;

/**
 * REQ-ACAD/asistencia.md §3.7, `RN-ACAD-194` a `-196` (decisión del usuario del 2026-12-22, sustituye el «no» original de §11.2):
 * toda respuesta que devuelve marcas de asistencia de menores, o recuentos derivados de ellas, deja filas `read` **sin valores**
 * (`ADR-035`, `AuditRecorder::recordRead()`) escritas **antes** de devolver los datos: si la escritura falla, no sale ninguno.
 *
 * El sujeto es lo que se consultó (pase, matrícula, grupo o alerta). `context` solo lleva la finalidad, el número de elementos
 * devueltos y, en los informes, el intervalo: nunca nombres ni tipos de marca.
 */
final class AttendanceReadAudit
{
    public const PURPOSE_ROLL = 'pase';

    public const PURPOSE_ROLL_LIST = 'listado_pases';

    public const PURPOSE_DAY_SHEET = 'hoja_del_dia';

    public const PURPOSE_ROLL_UPDATE = 'correccion_pase';

    public const PURPOSE_STUDENT_REPORT = 'informe_alumno';

    public const PURPOSE_GROUP_REPORT = 'informe_grupo';

    public const PURPOSE_JUSTIFICATION = 'justificacion';

    public const PURPOSE_ALERTS = 'alertas';

    public function __construct(private readonly AuditRecorder $audit) {}

    /**
     * Un pase pedido expresamente: deja fila aunque no tenga marcas (`RN-ACAD-195`), porque «nadie faltó» también es una respuesta.
     *
     * @param  self::PURPOSE_*  $purpose
     */
    public function roll(AttendanceRoll $roll, int $marks, string $purpose = self::PURPOSE_ROLL): void
    {
        $this->audit->recordRead('attendance_roll', (int) $roll->id, $roll->public_id, ['purpose' => $purpose, 'entries' => $marks]);
    }

    /**
     * Pases devueltos en bloque (listado y hoja del día): una fila por pase **con marcas** (`RN-ACAD-195`).
     *
     * @param  list<AttendanceRoll>  $rolls
     * @param  list<array<string, mixed>>  $views  la presentación de `$rolls`, en el mismo orden
     * @param  self::PURPOSE_*  $purpose
     */
    public function rolls(array $rolls, array $views, string $purpose): void
    {
        foreach ($rolls as $i => $roll) {
            $marks = count($views[$i]['marks']);

            if ($marks > 0) {
                $this->roll($roll, $marks, $purpose);
            }
        }
    }

    /** Marcas de una matrícula: deja fila aunque no haya ninguna. */
    public function enrollment(RosterEntry $entry, int $marks, ?string $from, ?string $to): void
    {
        $this->audit->recordRead('alum_enrollment', $entry->enrollmentId, $entry->publicId, array_filter(
            ['purpose' => self::PURPOSE_STUDENT_REPORT, 'entries' => $marks, 'from' => $from, 'to' => $to],
            static fn (mixed $value): bool => $value !== null,
        ));
    }

    /** Justificar un intervalo devuelve cuántas marcas había sin justificar. */
    public function justification(RosterEntry $entry, int $marks, string $from, string $to): void
    {
        $this->audit->recordRead('alum_enrollment', $entry->enrollmentId, $entry->publicId, [
            'purpose' => self::PURPOSE_JUSTIFICATION, 'entries' => $marks, 'from' => $from, 'to' => $to,
        ]);
    }

    /** Resumen de un grupo en un intervalo: una sola fila, sobre el grupo; `$students` es el número de alumnos devueltos. */
    public function group(GroupSummary $group, int $students, string $from, string $to): void
    {
        $this->audit->recordRead('group', $group->id, $group->publicId, [
            'purpose' => self::PURPOSE_GROUP_REPORT, 'entries' => $students, 'from' => $from, 'to' => $to,
        ]);
    }

    /**
     * Alertas devueltas (nombre del alumno y recuento de faltas): una fila por alerta.
     *
     * @param  list<AttendanceAlert>  $alerts
     */
    public function alerts(array $alerts): void
    {
        foreach ($alerts as $alert) {
            $this->audit->recordRead('attendance_alert', (int) $alert->id, $alert->public_id, ['purpose' => self::PURPOSE_ALERTS, 'entries' => 1]);
        }
    }
}
