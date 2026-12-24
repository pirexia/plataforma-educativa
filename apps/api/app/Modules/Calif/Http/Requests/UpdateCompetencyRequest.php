<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Modules\Calif\Application\CompetencyLimits;
use App\Modules\Calif\Http\Requests\Rules\PlainText;
use App\Support\Api\ValidationErrorBag;
use Illuminate\Support\Str;

/** REQ-CALIF/competencias-1.16-c.md §7, `PATCH /competencies/{public_id}`: `code`, `name_translations` y `position`. */
class UpdateCompetencyRequest extends CalifWriteRequest
{
    /**
     * Las reglas miran lo mismo que se lee, el cuerpo JSON, y no la *query* ni un formulario (issue #1045).
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->body();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'required', 'string', 'max:'.CompetencyLimits::MAX_CODE_LENGTH, new PlainText],
            'position' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.CompetencyLimits::MAX_POSITION],
        ];
    }

    /**
     * @return array{code?: string, name_translations?: mixed, position?: int}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, array_fill_keys(['academic_year', 'competency_catalog', 'template_key', 'template_version'], 'calif.validation.parent_immutable'), $errors);
        foreach (['code', 'position'] as $field) {
            if (array_key_exists($field, $body) && Str::trim((string) $body[$field]) === '') {
                $errors->add($field, 'calif.validation.required', 'calif.validation.required');
            }
        }

        $errors->throwIfAny();

        $input = [];

        if (array_key_exists('code', $body)) {
            $input['code'] = Str::trim((string) $body['code']);
        }

        if (array_key_exists('position', $body)) {
            $input['position'] = (int) $body['position'];
        }

        if (array_key_exists('name_translations', $body)) {
            $input['name_translations'] = $body['name_translations'];
        }

        return $input;
    }
}
