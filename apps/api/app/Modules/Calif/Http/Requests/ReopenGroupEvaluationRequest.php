<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\CalifInput;

/** REQ-CALIF/api.md §3, `POST …/reopening`: `reason` obligatorio, texto plano de 1 a 500 (`RN-CALIF-25`). */
class ReopenGroupEvaluationRequest extends CalifWriteRequest
{
    private const MAX_REASON_LENGTH = 500;

    public function reason(): string
    {
        $value = $this->body()['reason'] ?? null;

        if ($value === null || (is_string($value) && trim($value) === '')) {
            throw CalifErrors::invalid('reason', 'calif.validation.reason_required');
        }

        if (! is_string($value) || ! CalifInput::isSafeText($value) || mb_strlen(trim($value)) > self::MAX_REASON_LENGTH) {
            throw CalifErrors::invalid('reason', 'calif.validation.reason_invalid');
        }

        return trim($value);
    }
}
