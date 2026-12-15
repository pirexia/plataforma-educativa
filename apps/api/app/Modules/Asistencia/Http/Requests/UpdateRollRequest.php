<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-ACAD/asistencia.md §6.2, `PUT /attendance-rolls/{id}`: `version` (obligatoria), `recorded_at` (opcional) y `marks`
 * (lista completa). `group`, `date`, `timetable_session` y `academic_year` ⇒ `422 parent_immutable` (`RN-ACAD-161`,
 * `-160`). Solo forma: el resto es del servicio.
 */
class UpdateRollRequest extends AsistenciaRequest
{
    /**
     * @return array{version: int, recorded_at: ?string, has_recorded_at: bool, marks: list<array{enrollment: string, type: string}>}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        foreach (['group', 'date', 'timetable_session', 'academic_year'] as $immutable) {
            if (array_key_exists($immutable, $body)) {
                $errors->add($immutable, 'asistencia.validation.parent_immutable', 'asistencia.validation.parent_immutable');
            }
        }

        $version = $body['version'] ?? null;

        if (! is_int($version) || $version < 1) {
            array_key_exists('version', $body) ? self::malformed('version', $errors) : self::required('version', $errors);
        }

        $recorded = $body['recorded_at'] ?? null;

        if ($recorded !== null && ! self::isInstant($recorded)) {
            self::malformed('recorded_at', $errors);
        }

        $marks = self::marks($body, $errors);
        $errors->throwIfAny();

        return [
            'version' => (int) $version,
            'recorded_at' => $recorded === null ? null : (string) $recorded,
            'has_recorded_at' => $recorded !== null,
            'marks' => $marks ?? [],
        ];
    }
}
