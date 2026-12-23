<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §1.1, `POST /infant-cycle-levels` (`RN-INF-02`). */
class StoreInfantCycleLevelRequest extends InfWriteRequest
{
    /**
     * @return array{academic_year: string, education_level: string, age_cutoff_date: string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $input = [
            'academic_year' => $this->reference($body['academic_year'] ?? null, 'academic_year', $errors),
            'education_level' => $this->reference($body['education_level'] ?? null, 'education_level', $errors),
            'age_cutoff_date' => $this->cutoffDate($body['age_cutoff_date'] ?? null, $errors),
        ];
        $errors->throwIfAny();

        return $input;
    }
}
