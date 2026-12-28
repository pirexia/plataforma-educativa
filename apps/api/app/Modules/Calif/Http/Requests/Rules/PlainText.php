<?php

namespace App\Modules\Calif\Http\Requests\Rules;

use App\Modules\Calif\Application\CalifInput;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Un parámetro con NUL, controles o UTF-8 inválido no llega a la consulta: es `422`, no `500`. */
final class PlainText implements ValidationRule
{
    /** `code` publicado antes del issue #60: se conserva porque cambiarlo es incompatible (`ADR-038 §6.3`). */
    public const VALIDATION_CODE = 'core.validation.plain_text';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! CalifInput::isSafeText($value)) {
            $fail('validation.string')->translate();
        }
    }
}
