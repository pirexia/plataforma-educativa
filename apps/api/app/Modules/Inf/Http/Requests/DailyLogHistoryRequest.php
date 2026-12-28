<?php

namespace App\Modules\Inf\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Inf\Application\InfErrors;
use App\Modules\Inf\Domain\Models\DailyLog;

/** REQ-INF/api.md §2: `GET /infant-daily-logs` (histórico por cursor). Exige `student` o `group` (`INV-010`). */
class DailyLogHistoryRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'student' => ['nullable', 'string'],
            'group' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:'.DailyLog::STATUS_DRAFT.','.DailyLog::STATUS_PUBLISHED],
            'limit' => ['nullable', 'integer', 'min:1', 'max:60'],
            'cursor' => ['nullable', 'string'],
        ];
    }

    protected function passedValidation(): void
    {
        if (! $this->filled('student') && ! $this->filled('group')) {
            throw InfErrors::invalid('student', 'inf.validation.filter_required');
        }
    }

    /** @return array{student: ?string, group: ?string, from: ?string, to: ?string, status: ?string} */
    public function filters(): array
    {
        $value = fn (string $key): ?string => $this->filled($key) ? (string) $this->input($key) : null;

        return ['student' => $value('student'), 'group' => $value('group'), 'from' => $value('from'), 'to' => $value('to'), 'status' => $value('status')];
    }

    public function cursorValue(): ?string
    {
        return $this->filled('cursor') ? (string) $this->input('cursor') : null;
    }
}
