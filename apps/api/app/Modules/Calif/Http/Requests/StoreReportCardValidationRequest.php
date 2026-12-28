<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\ReportCardValidationService;

/** REQ-CALIF/boletines-1.17-b.md §6, `POST /report-cards/{public_id}/validation`: la versión del texto aceptado. */
class StoreReportCardValidationRequest extends CalifWriteRequest
{
    /** `INV-010`: solo se acepta el texto vigente. */
    public function assertCurrentStatement(): void
    {
        if (($this->body()['statement_version'] ?? null) !== ReportCardValidationService::STATEMENT_VERSION) {
            throw CalifErrors::invalid('statement_version', 'calif.validation.statement_version_outdated');
        }
    }
}
