<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;

/** REQ-CALIF/api.md §3, `POST …/closure`: `confirm_missing?` booleano. Se lee después de comprobar el ámbito. */
class CloseGroupEvaluationRequest extends CalifWriteRequest
{
    public function confirmMissing(): bool
    {
        $value = $this->body()['confirm_missing'] ?? false;

        if (! is_bool($value)) {
            throw CalifErrors::invalid('confirm_missing', 'validation.boolean', ['attribute' => 'confirm_missing']);
        }

        return $value;
    }
}
