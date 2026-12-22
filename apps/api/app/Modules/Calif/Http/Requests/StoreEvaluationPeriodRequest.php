<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;
use App\Support\I18n\TranslationsValidator;

/**
 * REQ-CALIF/api.md §2, `POST /evaluation-periods` (`RN-CALIF-02`, `-10`, `-12`). El curso académico es el de la etapa.
 */
class StoreEvaluationPeriodRequest extends CalifWriteRequest
{
    private const KINDS = ['parcial', 'final', 'extraordinaria'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name_translations' => ['nullable', 'array'],
            'position' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array{education_level: string, kind: string, academic_period: ?string, name_translations: array<string, string>, position: ?int}
     */
    public function payload(TranslationsValidator $translations): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, ['academic_year' => 'calif.validation.academic_year_not_allowed'], $errors);
        $level = CalifInput::reference($body['education_level'] ?? null, 'education_level', $errors);

        $kind = $body['kind'] ?? null;
        $academicPeriod = null;

        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            $errors->add('kind', 'calif.validation.kind_invalid', 'calif.validation.kind_invalid');
        } elseif ($kind === 'parcial') {
            if (($body['academic_period'] ?? null) === null) {
                $errors->add('academic_period', 'calif.validation.academic_period_required', 'calif.validation.academic_period_required');
            } else {
                $academicPeriod = CalifInput::reference($body['academic_period'], 'academic_period', $errors);
            }
        } elseif (($body['academic_period'] ?? null) !== null) {
            $errors->add('academic_period', 'calif.validation.not_applicable', 'calif.validation.not_applicable');
        }

        $names = $translations->validateForCreate($body['name_translations'] ?? null, 'name_translations', $errors, CalifInput::MAX_NAME_LENGTH);

        $errors->throwIfAny();

        return [
            'education_level' => (string) $level,
            'kind' => (string) $kind,
            'academic_period' => $academicPeriod,
            'name_translations' => (array) $names,
            'position' => isset($body['position']) ? (int) $body['position'] : null,
        ];
    }
}
