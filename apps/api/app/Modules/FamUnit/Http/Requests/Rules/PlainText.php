<?php

namespace App\Modules\FamUnit\Http\Requests\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Un parámetro con NUL, caracteres de control o UTF-8 inválido no llega a la consulta (PostgreSQL lo rechazaría con
 * `22021`, un `500`): es `422`.
 */
final class PlainText implements ValidationRule
{
    /** `code` publicado antes del issue #60: se conserva porque cambiarlo es incompatible (`ADR-038 §6.3`). */
    public const VALIDATION_CODE = 'core.validation.plain_text';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value) === 1)) {
            $fail('validation.string')->translate();
        }
    }
}
