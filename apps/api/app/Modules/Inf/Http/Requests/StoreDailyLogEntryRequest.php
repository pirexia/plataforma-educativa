<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Application\DailyLogEntryFields;
use App\Support\Api\ValidationErrorBag;
use Illuminate\Support\Str;

/** REQ-INF/api.md §2: `POST /infant-daily-log-entries`. */
class StoreDailyLogEntryRequest extends DailyLogRequest
{
    /** @return array{enrollment: string, date: string, client_ref: ?string, fields: array<string, mixed>} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $clientRef = $body['client_ref'] ?? null;

        if ($clientRef !== null && ! (is_string($clientRef) && Str::isUlid($clientRef))) {
            $errors->add('client_ref', 'inf.validation.client_ref_invalid', 'inf.validation.client_ref_invalid');
            $clientRef = null;
        }

        $payload = [
            'enrollment' => $this->reference($body['enrollment'] ?? null, 'enrollment', $errors),
            'date' => $this->logDate($body['date'] ?? null, $errors),
            'client_ref' => $clientRef,
            'fields' => DailyLogEntryFields::validate($body, '', $errors),
        ];
        $errors->throwIfAny();

        return $payload;
    }
}
