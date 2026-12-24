<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifInput;
use App\Support\Api\ValidationErrorBag;

/** REQ-CALIF/competencias-1.16-c.md §7, `POST /competency-catalogs` (`RN-CALIF-70`, `-71`). */
class StoreCompetencyCatalogRequest extends CalifWriteRequest
{
    /**
     * @return array{education_level: string, grading_scale: ?string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        CalifInput::rejectKeys($body, ['academic_year' => 'calif.validation.academic_year_not_allowed'], $errors);
        $level = CalifInput::reference($body['education_level'] ?? null, 'education_level', $errors);
        $scale = ($body['grading_scale'] ?? null) === null ? null : CalifInput::reference($body['grading_scale'], 'grading_scale', $errors);

        $errors->throwIfAny();

        return ['education_level' => (string) $level, 'grading_scale' => $scale];
    }
}
