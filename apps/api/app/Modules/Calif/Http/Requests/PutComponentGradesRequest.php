<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\ComponentService;

/**
 * REQ-CALIF/api.md §3, `PUT …/component-grades`: la forma de la lista. Los valores dependen de la escala y los valida
 * `ComponentService` (`INV-010`).
 */
class PutComponentGradesRequest extends CalifWriteRequest
{
    /** @return list<mixed> */
    public function items(): array
    {
        $items = $this->body()['grades'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw CalifErrors::invalid('grades', 'calif.validation.grades_required');
        }

        if (count($items) > ComponentService::MAX_GRADE_ITEMS) {
            throw CalifErrors::invalid('grades', 'calif.validation.too_many_items', ['max' => ComponentService::MAX_GRADE_ITEMS]);
        }

        return $items;
    }
}
