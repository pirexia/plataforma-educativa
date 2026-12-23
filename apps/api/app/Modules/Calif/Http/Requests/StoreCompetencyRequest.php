<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Modules\Calif\Application\CompetencyLimits;
use App\Modules\Calif\Http\Requests\Rules\PlainText;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;

/** REQ-CALIF/competencias-1.16-c.md §7, `POST /competency-catalogs/{public_id}/competencies` (`RN-CALIF-72`). */
class StoreCompetencyRequest extends CalifWriteRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:'.CompetencyLimits::MAX_CODE_LENGTH, new PlainText],
            'name_translations' => ['nullable', 'array'],
            'position' => ['nullable', 'integer', 'min:1', 'max:'.CompetencyLimits::MAX_POSITION],
        ];
    }

    /**
     * @return array{code: string, name_translations: array<string, string>, position: ?int}
     */
    public function payload(TranslationsValidator $translations): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, [
            'academic_year' => 'calif.validation.academic_year_not_allowed',
            'template_key' => 'calif.validation.parent_immutable',
            'template_version' => 'calif.validation.parent_immutable',
        ], $errors);
        $names = $translations->validateForCreate($body['name_translations'] ?? null, 'name_translations', $errors, CompetencyLimits::MAX_NAME_LENGTH);

        $errors->throwIfAny();

        return [
            'code' => trim((string) $body['code']),
            'name_translations' => (array) $names,
            'position' => isset($body['position']) ? (int) $body['position'] : null,
        ];
    }
}
