<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §4, `PATCH /report-card-settings`: solo `footer_translations` (`tutor_validation_required` es de `1.17-b`). */
class UpdateReportCardSettingsRequest extends CalifWriteRequest
{
    /**
     * @return array{footer_translations?: mixed}
     */
    public function payload(): array
    {
        return array_intersect_key($this->body(), ['footer_translations' => true]);
    }
}
