<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 12, `RN-ACAD-190`: `unjustified_absence_threshold` (entero de 1 a 999 o `null` = sin
 * alertas). La clave es obligatoria; el valor lo valida el servicio (`422 threshold_invalid`, `INV-010`).
 */
class PutSettingsRequest extends AsistenciaRequest
{
    public function threshold(): mixed
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        if (! array_key_exists('unjustified_absence_threshold', $body)) {
            self::required('unjustified_absence_threshold', $errors);
        }

        $errors->throwIfAny();

        return $body['unjustified_absence_threshold'];
    }
}
