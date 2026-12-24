<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Modules\Calif\Http\Requests\Rules\PlainText;
use App\Support\Api\ValidationErrorBag;

/**
 * REQ-CALIF/api.md §4, `POST /report-card-runs`: `group_evaluation` **o** `evaluation_period`, exactamente uno. El curso
 * es el del padre (`RN-CALIF-02`).
 */
class StoreReportCardRunRequest extends CalifWriteRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'group_evaluation' => ['required_without:evaluation_period', 'prohibits:evaluation_period', 'string', 'max:64', new PlainText],
            'evaluation_period' => ['required_without:group_evaluation', 'string', 'max:64', new PlainText],
        ];
    }

    /** @return array{0: string|null, 1: string|null} evaluación de grupo y período */
    public function targets(): array
    {
        $errors = new ValidationErrorBag;
        CalifInput::rejectKeys($this->body(), ['academic_year' => 'calif.validation.academic_year_not_allowed'], $errors);
        $errors->throwIfAny();

        return [
            $this->filled('group_evaluation') ? $this->string('group_evaluation')->value() : null,
            $this->filled('evaluation_period') ? $this->string('evaluation_period')->value() : null,
        ];
    }
}
