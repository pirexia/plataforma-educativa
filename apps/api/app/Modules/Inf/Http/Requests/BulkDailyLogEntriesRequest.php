<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Application\DailyLogEntryFields;
use App\Support\Api\ValidationErrorBag;
use Illuminate\Support\Str;

/** REQ-INF/api.md §2: `POST /infant-daily-logs/bulk-entries`. */
class BulkDailyLogEntriesRequest extends DailyLogRequest
{
    /** @return array{group: string, date: string, entries: list<array<string, mixed>>, excluded: list<string>} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $entries = $body['entries'] ?? null;
        $clean = [];

        if (! is_array($entries) || ! array_is_list($entries) || $entries === [] || count($entries) > (int) config('inf.bulk.max_entries')) {
            $errors->add('entries', 'inf.validation.entries_invalid', 'inf.validation.entries_invalid', ['max' => (int) config('inf.bulk.max_entries')]);
        } else {
            foreach ($entries as $i => $entry) {
                $clean[] = DailyLogEntryFields::validate(is_array($entry) ? $entry : [], "entries.{$i}.", $errors);
            }
        }

        $excluded = $body['excluded_enrollments'] ?? [];

        if (! is_array($excluded) || array_filter($excluded, static fn ($v): bool => ! is_string($v) || ! Str::isUlid($v)) !== []) {
            $errors->add('excluded_enrollments', 'inf.validation.excluded_not_in_group', 'inf.validation.excluded_not_in_group');
            $excluded = [];
        }

        $payload = [
            'group' => $this->reference($body['group'] ?? null, 'group', $errors),
            'date' => $this->logDate($body['date'] ?? null, $errors),
            'entries' => $clean,
            'excluded' => array_values($excluded),
        ];
        $errors->throwIfAny();

        return $payload;
    }
}
