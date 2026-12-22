<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;

/** REQ-CALIF/api.md §2, `POST /grading-scale-assignments` (`RN-CALIF-02`, `-03`, `-15`). */
class StoreGradingScaleAssignmentRequest extends CalifWriteRequest
{
    /**
     * @return array{education_level: string, subject: ?string, grading_scale: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, ['academic_year' => 'calif.validation.academic_year_not_allowed'], $errors);
        $level = CalifInput::reference($body['education_level'] ?? null, 'education_level', $errors);
        $subject = ($body['subject'] ?? null) === null ? null : CalifInput::reference($body['subject'], 'subject', $errors);
        $scale = CalifInput::reference($body['grading_scale'] ?? null, 'grading_scale', $errors);

        $errors->throwIfAny();

        return ['education_level' => (string) $level, 'subject' => $subject, 'grading_scale' => (string) $scale];
    }
}
