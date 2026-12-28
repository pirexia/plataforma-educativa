<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §2: `POST /infant-daily-logs`. */
class StoreDailyLogRequest extends DailyLogRequest
{
    /** @return array{enrollment: string, date: string, mood: ?string, day_notes: ?string} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $payload = [
            'enrollment' => $this->reference($body['enrollment'] ?? null, 'enrollment', $errors),
            'date' => $this->logDate($body['date'] ?? null, $errors),
            'mood' => $this->mood($body['mood'] ?? null, $errors),
            'day_notes' => $this->dayNotes($body['day_notes'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $payload;
    }
}
