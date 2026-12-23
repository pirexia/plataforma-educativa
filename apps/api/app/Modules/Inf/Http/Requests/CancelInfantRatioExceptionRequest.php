<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.5, anulación: `reason` obligatoria (se guarda en `justification` de la fila `anulacion`). */
class CancelInfantRatioExceptionRequest extends InfWriteRequest
{
    public function reason(): string
    {
        $errors = new ValidationErrorBag;
        $reason = $this->justification($this->body()['reason'] ?? null, 'reason', $errors);
        $errors->throwIfAny();

        return $reason;
    }
}
