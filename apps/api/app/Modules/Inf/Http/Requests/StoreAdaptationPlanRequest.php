<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Application\AdaptationDays;
use App\Modules\Inf\Application\DailyLogEntryFields;
use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §4: `POST /infant-adaptation-plans`. */
class StoreAdaptationPlanRequest extends InfWriteRequest
{
    /** @return array{enrollment: string, notes: ?string, days: list<array{date: string, planned_entry: string, planned_exit: string}>} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $payload = [
            'enrollment' => $this->reference($body['enrollment'] ?? null, 'enrollment', $errors),
            'notes' => DailyLogEntryFields::text($body['notes'] ?? null, 'notes', (int) config('inf.text.notes_max'), $errors),
            'days' => AdaptationDays::validate($body['days'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $payload;
    }
}
