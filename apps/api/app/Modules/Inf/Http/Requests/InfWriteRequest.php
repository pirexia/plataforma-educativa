<?php

namespace App\Modules\Inf\Http\Requests;

use App\Http\Requests\ApiFormRequest;
use App\Modules\Inf\Domain\AgeBand;
use App\Support\Api\ValidationErrorBag;

/**
 * Base de las escrituras de `inf`: la validación (`INV-010`) va en `payload()`, sobre el cuerpo JSON en crudo, para que el
 * `404` del recurso de la ruta vaya antes que cualquier `422` (api.md, reglas comunes).
 */
abstract class InfWriteRequest extends ApiFormRequest
{
    private const CONTROL_CHARACTERS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    /** La misma longitud que los `CHECK` de `infant_cycle_authorizations.reference` e `issuing_body` (datos.md §1.6). */
    private const AUTHORIZATION_TEXT_MAX = 500;

    /** La misma longitud que el `CHECK` de `infant_ratio_rules.legal_reference` (datos.md §1.3). */
    private const LEGAL_REFERENCE_MAX = 500;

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
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $decoded = json_decode($this->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** `public_id` de una referencia del cuerpo; ausente o mal formada ⇒ `*_not_found` en su campo. */
    protected function reference(mixed $value, string $field, ValidationErrorBag $errors): string
    {
        if (! is_string($value) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $value) !== 1) {
            $errors->add($field, "inf.validation.{$field}_not_found", "inf.validation.{$field}_not_found");

            return '';
        }

        return $value;
    }

    protected function ageBand(mixed $value, ValidationErrorBag $errors): string
    {
        if (! is_string($value) || AgeBand::tryFrom($value) === null) {
            $errors->add('age_band', 'inf.validation.age_band_invalid', 'inf.validation.age_band_invalid');

            return '';
        }

        return $value;
    }

    protected function cutoffDate(mixed $value, ValidationErrorBag $errors): string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $errors->add('age_cutoff_date', 'inf.validation.cutoff_required', 'inf.validation.cutoff_required');

            return '';
        }

        return $value;
    }

    /** `RN-INF-04`: entero ≥ 1 (y dentro del `integer` del motor). */
    protected function maximum(mixed $value, ValidationErrorBag $errors): int
    {
        if (! is_int($value) || $value < 1 || $value > 2147483647) {
            $errors->add('max_students_per_group', 'inf.validation.max_invalid', 'inf.validation.max_invalid');

            return 0;
        }

        return $value;
    }

    /** `RN-INF-04`: referencia normativa obligatoria, recortada y sin caracteres de control. */
    protected function legalReference(mixed $value, ValidationErrorBag $errors): string
    {
        $text = is_string($value) ? trim($value) : '';

        if ($text === '') {
            $errors->add('legal_reference', 'inf.validation.legal_reference_required', 'inf.validation.legal_reference_required');
        } elseif (! mb_check_encoding($text, 'UTF-8') || preg_match(self::CONTROL_CHARACTERS, $text) === 1) {
            $errors->add('legal_reference', 'inf.validation.text_invalid', 'inf.validation.text_invalid');
        } elseif (mb_strlen($text) > self::LEGAL_REFERENCE_MAX) {
            $errors->add('legal_reference', 'inf.validation.text_too_long', 'inf.validation.text_too_long');
        }

        return $text;
    }

    /** `reference` e `issuing_body`: obligatorios, recortados, sin caracteres de control, máximo 500. */
    protected function requiredText(mixed $value, string $field, ValidationErrorBag $errors): string
    {
        $text = is_string($value) ? trim($value) : '';

        if ($text === '') {
            $errors->add($field, "inf.validation.{$field}_required", "inf.validation.{$field}_required");

            return '';
        }

        $this->checkText($text, $field, self::AUTHORIZATION_TEXT_MAX, $errors);

        return $text;
    }

    /** Texto libre opcional (`notes`): recortado; vacío equivale a nulo. */
    protected function optionalText(mixed $value, string $field, int $max, ValidationErrorBag $errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $errors->add($field, 'inf.validation.text_invalid', 'inf.validation.text_invalid');

            return null;
        }

        $text = trim($value);
        $this->checkText($text, $field, $max, $errors);

        return $text === '' ? null : $text;
    }

    /** `RN-INF-07`: justificación de una concesión o motivo de su anulación, obligatoria y recortada. */
    protected function justification(mixed $value, string $field, ValidationErrorBag $errors): string
    {
        $text = is_string($value) ? trim($value) : '';

        if ($text === '') {
            $errors->add($field, 'inf.validation.justification_required', 'inf.validation.justification_required');

            return '';
        }

        $this->checkText($text, $field, (int) config('inf.text.justification_max'), $errors);

        return $text;
    }

    /** Fecha civil `AAAA-MM-DD` de una autorización. */
    protected function civilDate(mixed $value, string $field, string $code, ValidationErrorBag $errors): string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $errors->add($field, $code, $code);

            return '';
        }

        return $value;
    }

    private function checkText(string $text, string $field, int $max, ValidationErrorBag $errors): void
    {
        if (! mb_check_encoding($text, 'UTF-8') || preg_match(self::CONTROL_CHARACTERS, $text) === 1) {
            $errors->add($field, 'inf.validation.text_invalid', 'inf.validation.text_invalid');
        } elseif (mb_strlen($text) > $max) {
            $errors->add($field, 'inf.validation.text_too_long', 'inf.validation.text_too_long');
        }
    }
}
