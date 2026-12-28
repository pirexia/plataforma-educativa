<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §2: `POST /infant-daily-logs/group-publication`. */
class DailyLogGroupPublicationRequest extends DailyLogRequest
{
    /** @return array{group: string, date: string} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $payload = [
            'group' => $this->reference($body['group'] ?? null, 'group', $errors),
            'date' => $this->logDate($body['date'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $payload;
    }
}
