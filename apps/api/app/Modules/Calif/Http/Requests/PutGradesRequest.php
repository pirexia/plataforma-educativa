<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\GradeService;

/**
 * REQ-CALIF/api.md §2, `PUT …/grades`: la forma del conjunto. Los valores dependen de la escala y los valida
 * `GradeService` (`INV-010`).
 */
class PutGradesRequest extends CalifWriteRequest
{
    /** @return list<mixed> */
    public function items(): array
    {
        $items = $this->body()['grades'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw CalifErrors::invalid('grades', 'calif.validation.grades_required');
        }

        if (count($items) > GradeService::MAX_ITEMS) {
            throw CalifErrors::invalid('grades', 'calif.validation.too_many_items', ['max' => GradeService::MAX_ITEMS]);
        }

        return $items;
    }
}
