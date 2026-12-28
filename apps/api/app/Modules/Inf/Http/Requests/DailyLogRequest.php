<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Application\DailyLogEntryFields;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Support\Api\ValidationErrorBag;

/**
 * REQ-INF/api.md §2 (1.18-b, `REQ-INF-003`, `INV-010`): piezas comunes de los cuerpos del parte.
 */
abstract class DailyLogRequest extends InfWriteRequest
{
    /**
     * El cuerpo JSON en crudo: el servicio valida lo que depende de la fila (el `404` va antes).
     *
     * @return array<string, mixed>
     */
    public function raw(): array
    {
        return $this->body();
    }

    protected function logDate(mixed $value, ValidationErrorBag $errors): string
    {
        return $this->civilDate($value, 'date', 'inf.validation.date_invalid', $errors);
    }

    protected function mood(mixed $value, ValidationErrorBag $errors): ?string
    {
        if ($value !== null && ! in_array($value, DailyLog::MOODS, true)) {
            $errors->add('mood', 'inf.validation.mood_invalid', 'inf.validation.mood_invalid');

            return null;
        }

        return $value;
    }

    protected function dayNotes(mixed $value, ValidationErrorBag $errors): ?string
    {
        return DailyLogEntryFields::text($value, 'day_notes', (int) config('inf.text.day_notes_max'), $errors);
    }
}
