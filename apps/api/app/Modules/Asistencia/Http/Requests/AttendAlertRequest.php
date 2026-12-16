<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 14, `RN-ACAD-192`: `status` solo admite `atendida` (una alerta no se reabre por la API).
 */
class AttendAlertRequest extends AsistenciaRequest
{
    public function validateBody(): void
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        if (! array_key_exists('status', $body)) {
            self::required('status', $errors);
        } elseif ($body['status'] !== 'atendida') {
            self::malformed('status', $errors);
        }

        $errors->throwIfAny();
    }
}
