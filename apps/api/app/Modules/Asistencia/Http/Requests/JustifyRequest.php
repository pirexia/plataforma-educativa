<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 9, `RN-ACAD-184`: `enrollment` (`public_id`), `from` y `to` (fechas). Solo valida la
 * **forma** (el intervalo y la pertenencia son de negocio y van en el servicio, `INV-010`, tras superar el ámbito). Sin motivo, texto
 * ni fichero (`OPEN-ACAD-48`).
 */
class JustifyRequest extends AsistenciaRequest
{
    /**
     * @return array{enrollment: string, from: string, to: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        $enrollment = $body['enrollment'] ?? null;

        if (! is_string($enrollment) || $enrollment === '' || strlen($enrollment) > 64) {
            array_key_exists('enrollment', $body) ? self::malformed('enrollment', $errors) : self::required('enrollment', $errors);
        }

        foreach (['from', 'to'] as $field) {
            if (! self::isDate($body[$field] ?? null)) {
                array_key_exists($field, $body) ? self::malformed($field, $errors) : self::required($field, $errors);
            }
        }

        $errors->throwIfAny();

        return ['enrollment' => (string) $enrollment, 'from' => (string) $body['from'], 'to' => (string) $body['to']];
    }
}
