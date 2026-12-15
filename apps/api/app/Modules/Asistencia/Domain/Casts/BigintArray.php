<?php

namespace App\Modules\Asistencia\Domain\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * REQ-ACAD/asistencia.md §5.1 (1.13-a2): columna `bigint[]` de PostgreSQL (`roster_enrollment_ids`) como `list<int>`.
 * PostgreSQL la devuelve como literal `{1,2,3}`; se escribe con el mismo literal, que solo admite enteros.
 *
 * @implements CastsAttributes<list<int>, array<int, mixed>>
 */
final class BigintArray implements CastsAttributes
{
    /** @return list<int> */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '{}' || $value === '') {
            return [];
        }

        return array_map('intval', explode(',', trim((string) $value, '{}')));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException("{$key} debe ser una lista de enteros.");
        }

        foreach ($value as $item) {
            if (! is_int($item)) {
                throw new InvalidArgumentException("{$key} debe ser una lista de enteros.");
            }
        }

        return '{'.implode(',', $value).'}';
    }
}
