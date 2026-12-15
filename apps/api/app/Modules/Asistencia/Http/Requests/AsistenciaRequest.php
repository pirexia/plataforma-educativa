<?php

namespace App\Modules\Asistencia\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Support\Api\ValidationErrorBag;
use Carbon\CarbonImmutable;

/**
 * Base de las peticiones de escritura de `asistencia`. Solo valida la **forma** del cuerpo (tipos), que no depende de ningún
 * dato del centro y por tanto no revela nada (`RN-ACAD-181`, C2). Toda validación de negocio (`INV-010`) es del servicio y
 * llega **después** de superar el ámbito.
 */
abstract class AsistenciaRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Cuerpo JSON en crudo (`ConvertEmptyStringsToNull` y `TrimStrings` no deben alterar lo que envía el cliente).
     *
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $decoded = json_decode($this->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    protected static function required(string $field, ValidationErrorBag $errors): void
    {
        $errors->add($field, 'asistencia.validation.required', 'asistencia.validation.required');
    }

    protected static function malformed(string $field, ValidationErrorBag $errors): void
    {
        $errors->add($field, 'asistencia.validation.invalid', 'asistencia.validation.invalid');
    }

    /** `AAAA-MM-DD` real. */
    protected static function isDate(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return false;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }

    /** ISO 8601 con zona. */
    protected static function isInstant(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})\z/', $value) !== 1) {
            return false;
        }

        try {
            CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * `marks`: lista de `{enrollment, type}`; solo se comprueba la forma (el tipo y la pertenencia son de negocio).
     *
     * @param  array<string, mixed>  $body
     * @return list<array{enrollment: string, type: string}>|null
     */
    protected static function marks(array $body, ValidationErrorBag $errors): ?array
    {
        if (! array_key_exists('marks', $body)) {
            self::required('marks', $errors);

            return null;
        }

        $marks = $body['marks'];

        if (! is_array($marks) || ! array_is_list($marks)) {
            self::malformed('marks', $errors);

            return null;
        }

        $clean = [];

        foreach ($marks as $mark) {
            if (! is_array($mark) || ! is_string($mark['enrollment'] ?? null) || ! is_string($mark['type'] ?? null) || $mark['enrollment'] === '' || strlen($mark['enrollment']) > 64) {
                self::malformed('marks', $errors);

                return null;
            }

            $clean[] = ['enrollment' => $mark['enrollment'], 'type' => $mark['type']];
        }

        return $clean;
    }
}
