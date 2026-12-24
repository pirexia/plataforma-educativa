<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\CompetencyResultService;

/**
 * REQ-CALIF/competencias-1.16-c.md §7, `PUT …/competency-results`: la forma del conjunto; el resto lo valida
 * `CompetencyResultService` (`INV-010`).
 */
class PutCompetencyResultsRequest extends CalifWriteRequest
{
    /** @return list<mixed> */
    public function items(): array
    {
        $items = $this->body()['results'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw CalifErrors::invalid('results', 'calif.validation.results_required');
        }

        if (count($items) > CompetencyResultService::MAX_ITEMS) {
            throw CalifErrors::invalid('results', 'calif.validation.too_many_items', ['max' => CompetencyResultService::MAX_ITEMS]);
        }

        return $items;
    }
}
