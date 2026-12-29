<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §4, `PATCH /report-card-settings`: `footer_translations` y `tutor_validation_required` (`1.17-b`). */
class UpdateReportCardSettingsRequest extends CalifWriteRequest
{
    /**
     * @return array{footer_translations?: mixed, tutor_validation_required?: mixed}
     */
    public function payload(): array
    {
        return array_intersect_key($this->body(), ['footer_translations' => true, 'tutor_validation_required' => true]);
    }
}
