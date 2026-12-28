<?php

namespace App\Modules\Inf\Application;

use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Support\Api\ValidationErrorBag;

/**
 * REQ-INF/api.md §2, funcional.md `RN-INF-22`, `-23` (1.18-b, `REQ-INF-003`, `INV-010`): campos de una anotación según su
 * tipo, con los mismos vocabularios y longitudes que los `CHECK` de la tabla. `$prefix` sitúa el error en el masivo
 * (`entries.2.meal_amount`).
 */
final class DailyLogEntryFields
{
    /** Campos propios de cada tipo (todos obligatorios en el suyo). */
    private const BY_KIND = [
        'comida' => ['meal_service', 'meal_amount'],
        'descanso' => ['sleep_minutes', 'sleep_quality'],
        'higiene' => ['hygiene_kind'],
        'hito' => [],
        'reposicion' => ['supply_item'],
    ];

    private const VOCABULARIES = [
        'meal_service' => DailyLogEntry::MEAL_SERVICES,
        'meal_amount' => DailyLogEntry::MEAL_AMOUNTS,
        'sleep_quality' => DailyLogEntry::SLEEP_QUALITIES,
        'hygiene_kind' => DailyLogEntry::HYGIENE_KINDS,
        'supply_item' => DailyLogEntry::SUPPLY_ITEMS,
    ];

    /** Lo editable de una anotación (`kind` no se cambia). */
    public const EDITABLE = ['occurred_at', 'meal_service', 'meal_amount', 'sleep_minutes', 'sleep_quality', 'hygiene_kind', 'supply_item', 'detail'];

    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed> `kind` y todas las columnas editables (`null` las que no correspondan)
     */
    public static function validate(array $raw, string $prefix, ValidationErrorBag $errors): array
    {
        $kind = $raw['kind'] ?? null;
        $clean = ['kind' => $kind] + array_fill_keys(self::EDITABLE, null);
        $add = static function (string $field, string $code) use ($prefix, $errors): void {
            $errors->add($prefix.$field, $code, $code);
        };

        if (! is_string($kind) || ! isset(self::BY_KIND[$kind])) {
            $add('kind', 'inf.validation.kind_invalid');

            return $clean;
        }

        foreach ([...array_keys(self::VOCABULARIES), 'sleep_minutes'] as $field) {
            $value = $raw[$field] ?? null;

            if (! in_array($field, self::BY_KIND[$kind], true)) {
                if ($value !== null) {
                    $add($field, 'inf.validation.field_not_allowed_for_kind');
                }
            } elseif ($value === null) {
                $add($field, 'inf.validation.field_required_for_kind');
            } elseif ($field === 'sleep_minutes') {
                is_int($value) && $value >= 0 && $value <= 1440 ? $clean[$field] = $value : $add($field, 'inf.validation.sleep_minutes_invalid');
            } else {
                in_array($value, self::VOCABULARIES[$field], true) ? $clean[$field] = $value : $add($field, 'inf.validation.value_invalid');
            }
        }

        $time = $raw['occurred_at'] ?? null;

        if ($time !== null) {
            is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1
                ? $clean['occurred_at'] = $time
                : $add('occurred_at', 'inf.validation.value_invalid');
        }

        $clean['detail'] = self::text($raw['detail'] ?? null, $prefix.'detail', (int) config('inf.text.detail_max'), $errors);

        // Un hito sin texto no dice nada (un valor que no es texto ya tiene su error).
        if ($kind === 'hito' && $clean['detail'] === null && (is_string($raw['detail'] ?? '') || ! isset($raw['detail']))) {
            $add('detail', 'inf.validation.field_required_for_kind');
        }

        return $clean;
    }

    /** Texto libre opcional: recortado, sin caracteres de control y con longitud máxima; vacío equivale a nulo. */
    public static function text(mixed $value, string $field, int $max, ValidationErrorBag $errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            $errors->add($field, 'inf.validation.text_invalid', 'inf.validation.text_invalid');

            return null;
        }

        $text = trim($value);

        if (mb_strlen($text) > $max) {
            $errors->add($field, 'inf.validation.text_too_long', 'inf.validation.text_too_long');
        }

        return $text === '' ? null : $text;
    }
}
