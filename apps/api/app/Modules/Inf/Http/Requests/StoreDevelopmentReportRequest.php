<?php

namespace App\Modules\Inf\Http\Requests;

use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §3.2: `POST /infant-development-reports`. */
class StoreDevelopmentReportRequest extends InfWriteRequest
{
    /** @return array{enrollment: string, kind: string, period: ?string} */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $kind = $body['kind'] ?? null;
        $period = $body['period'] ?? null;

        if (! in_array($kind, DevelopmentReport::KINDS, true)) {
            $errors->add('kind', 'inf.validation.report_kind_invalid', 'inf.validation.report_kind_invalid');
        } elseif ($kind === DevelopmentReport::KIND_PERIOD && $period === null) {
            $errors->add('period', 'inf.validation.period_required', 'inf.validation.period_required');
        } elseif ($kind === DevelopmentReport::KIND_FINAL && $period !== null) {
            $errors->add('period', 'inf.validation.period_not_allowed', 'inf.validation.period_not_allowed');
        } elseif ($period !== null && (! is_string($period) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $period) !== 1)) {
            $errors->add('period', 'inf.validation.period_not_in_academic_year', 'inf.validation.period_not_in_academic_year');
        }

        $enrollment = $this->reference($body['enrollment'] ?? null, 'enrollment', $errors);
        $errors->throwIfAny();

        return ['enrollment' => $enrollment, 'kind' => (string) $kind, 'period' => $period === null ? null : (string) $period];
    }
}
