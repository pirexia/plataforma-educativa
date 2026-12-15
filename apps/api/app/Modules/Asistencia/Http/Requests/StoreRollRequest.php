<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-ACAD/asistencia.md §6.2, `POST /attendance-rolls`: `group`, `date`, `timetable_session` (opcional), `recorded_at`
 * (opcional) y `marks`. `academic_year` no se admite (`RN-ACAD-160`). Solo forma: el resto es del servicio.
 */
class StoreRollRequest extends AsistenciaRequest
{
    /**
     * @return array{group: string, date: string, timetable_session: ?string, recorded_at: ?string, marks: list<array{enrollment: string, type: string}>}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        if (array_key_exists('academic_year', $body)) {
            $errors->add('academic_year', 'asistencia.validation.academic_year_not_allowed', 'asistencia.validation.academic_year_not_allowed');
        }

        $group = $body['group'] ?? null;

        if (! is_string($group) || $group === '' || strlen($group) > 64) {
            array_key_exists('group', $body) ? self::malformed('group', $errors) : self::required('group', $errors);
        }

        $date = $body['date'] ?? null;

        if (! self::isDate($date)) {
            array_key_exists('date', $body) ? self::malformed('date', $errors) : self::required('date', $errors);
        }

        $session = $body['timetable_session'] ?? null;

        if ($session !== null && (! is_string($session) || $session === '' || strlen($session) > 64)) {
            self::malformed('timetable_session', $errors);
        }

        $recorded = $body['recorded_at'] ?? null;

        if ($recorded !== null && ! self::isInstant($recorded)) {
            self::malformed('recorded_at', $errors);
        }

        $marks = self::marks($body, $errors);
        $errors->throwIfAny();

        return [
            'group' => (string) $group,
            'date' => (string) $date,
            'timetable_session' => $session === null ? null : (string) $session,
            'recorded_at' => $recorded === null ? null : (string) $recorded,
            'marks' => $marks ?? [],
        ];
    }
}
