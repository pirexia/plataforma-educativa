<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.3, `POST /infant-ratio-rules` (`RN-INF-04`). */
class StoreInfantRatioRuleRequest extends InfWriteRequest
{
    /**
     * @return array{academic_year: string, age_band: string, max_students_per_group: int, legal_reference: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $input = [
            'academic_year' => $this->reference($body['academic_year'] ?? null, 'academic_year', $errors),
            'age_band' => $this->ageBand($body['age_band'] ?? null, $errors),
            'max_students_per_group' => $this->maximum($body['max_students_per_group'] ?? null, $errors),
            'legal_reference' => $this->legalReference($body['legal_reference'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $input;
    }
}
