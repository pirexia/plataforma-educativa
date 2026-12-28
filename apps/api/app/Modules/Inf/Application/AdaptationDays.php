<?php

namespace App\Modules\Inf\Application;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-INF/funcional.md `RN-INF-60`, §13.5.2 punto 2 (1.18-d, `REQ-INF-004`, `INV-010`): forma del calendario `days[]`. Cada
 * error lleva la posición (`days.1.planned_exit`). Lo que depende de la fila (curso, matrícula) lo valida el servicio.
 */
final class AdaptationDays
{
    private const DATE = '/^(\d{4})-(\d{2})-(\d{2})$/';

    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    /**
     * @return list<array{date: string, planned_entry: string, planned_exit: string}> vacía si hay errores
     */
    public static function validate(mixed $value, ValidationErrorBag $errors): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            self::add($errors, 'days', 'days_required');

            return [];
        }

        $max = (int) config('inf.adaptation.max_days');

        if (count($value) > $max) {
            $errors->add('days', 'inf.validation.days_too_many', 'inf.validation.days_too_many', ['max' => $max]);

            return [];
        }

        $days = [];
        $seen = [];

        foreach ($value as $index => $raw) {
            $raw = is_array($raw) ? $raw : [];
            $date = $raw['date'] ?? null;
            $dateOk = is_string($date) && preg_match(self::DATE, $date, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);

            if (! $dateOk) {
                self::add($errors, "days.{$index}.date", 'date_invalid');
            } elseif (isset($seen[$date])) {
                self::add($errors, "days.{$index}.date", 'day_duplicated');
            } else {
                $seen[$date] = true;
            }

            $times = [];

            foreach (['planned_entry', 'planned_exit'] as $field) {
                $time = $raw[$field] ?? null;

                if (! is_string($time) || preg_match(self::TIME, $time) !== 1) {
                    self::add($errors, "days.{$index}.{$field}", 'time_invalid');
                } else {
                    $times[$field] = $time;
                }
            }

            if (count($times) === 2 && $times['planned_exit'] <= $times['planned_entry']) {
                self::add($errors, "days.{$index}.planned_exit", 'exit_before_entry');
            }

            if ($dateOk && count($times) === 2) {
                $days[] = ['date' => $date, 'planned_entry' => $times['planned_entry'], 'planned_exit' => $times['planned_exit']];
            }
        }

        return $errors->isEmpty() ? $days : [];
    }

    private static function add(ValidationErrorBag $errors, string $field, string $code): void
    {
        $errors->add($field, "inf.validation.{$code}", "inf.validation.{$code}");
    }
}
