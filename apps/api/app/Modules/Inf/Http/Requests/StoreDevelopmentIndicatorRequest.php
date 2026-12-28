<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §3.1: `POST /infant-development-indicators`. El texto lo valida el servicio (`ADR-062`). */
class StoreDevelopmentIndicatorRequest extends InfWriteRequest
{
    /** @return array{academic_year: string, area: string, age_band: string, position: int, text: mixed} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $area = $body['area'] ?? null;

        if (! in_array($area, DevelopmentIndicator::AREAS, true)) {
            $errors->add('area', 'inf.validation.area_invalid', 'inf.validation.area_invalid');
        }

        $position = $body['position'] ?? null;

        if (! is_int($position) || $position < 1 || $position > 2147483647) {
            $errors->add('position', 'inf.validation.position_invalid', 'inf.validation.position_invalid');
        }

        $payload = [
            'academic_year' => $this->reference($body['academic_year'] ?? null, 'academic_year', $errors),
            'age_band' => $this->ageBand($body['age_band'] ?? null, $errors),
            'text' => $body['text'] ?? null,
        ];
        $errors->throwIfAny();

        return $payload + ['area' => (string) $area, 'position' => (int) $position];
    }
}
