<?php

namespace App\Modules\Calif\Application;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-02`, `-03`, `INV-010` (1.16-a): piezas comunes de la validación de los cuerpos.
 */
final class CalifInput
{
    /** Longitud máxima del nombre traducible (la de la estructura académica). */
    public const MAX_NAME_LENGTH = 255;

    private const CONTROL_CHARACTERS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    /** UTF-8 válido y sin NUL ni controles: lo demás sería un error del motor (`500`). */
    public static function isSafeText(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && preg_match(self::CONTROL_CHARACTERS, $value) !== 1;
    }

    /** `public_id` de un padre del cuerpo; ausente o mal formado ⇒ `parent_not_found` en su campo. */
    public static function reference(mixed $value, string $field, ValidationErrorBag $errors): ?string
    {
        if (! is_string($value) || trim($value) === '' || ! self::isSafeText($value)) {
            $errors->add($field, 'calif.validation.parent_not_found', 'calif.validation.parent_not_found');

            return null;
        }

        return trim($value);
    }

    /**
     * `RN-CALIF-02`: claves que un cuerpo no admite.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $keys  clave => código `calif.validation.*`
     */
    public static function rejectKeys(array $body, array $keys, ValidationErrorBag $errors): void
    {
        foreach ($keys as $key => $code) {
            if (array_key_exists($key, $body)) {
                $errors->add($key, $code, $code);
            }
        }
    }
}
