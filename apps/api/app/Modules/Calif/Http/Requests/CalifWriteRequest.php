<?php

namespace App\Modules\Calif\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/**
 * Base de las escrituras de `calif`: la forma en `rules()`, la validación de negocio (`INV-010`) en `payload()`.
 */
abstract class CalifWriteRequest extends ApiFormRequest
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
     * Cuerpo JSON en crudo: `ConvertEmptyStringsToNull` y `TrimStrings` convertirían `""` en `null`, y en un nombre
     * traducible son cosas distintas (`ADR-062 §5.2`).
     *
     * @return array<string, mixed>
     */
    protected function body(): array
    {
        $decoded = json_decode($this->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
