<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\ReportCardValidationService;

/**
 * REQ-CALIF/boletines-1.17-b.md §6 y P7, `POST /group-evaluations/{public_id}/report-card-validations`: versión del
 * texto y lista explícita de 1 a 100 boletines, sin repetidos.
 */
class StoreReportCardValidationBatchRequest extends StoreReportCardValidationRequest
{
    /** @return list<string> */
    public function reportCards(): array
    {
        $cards = $this->body()['report_cards'] ?? null;

        $valid = is_array($cards) && array_is_list($cards) && $cards !== [] && count($cards) <= ReportCardValidationService::MAX_BATCH
            && array_filter($cards, static fn (mixed $c): bool => ! is_string($c) || preg_match('/^[0-9A-Za-z]{26}$/', $c) !== 1) === []
            && count(array_unique($cards)) === count($cards);

        if (! $valid) {
            throw CalifErrors::invalid('report_cards', 'calif.validation.report_cards_invalid', ['max' => ReportCardValidationService::MAX_BATCH]);
        }

        return $cards;
    }
}
