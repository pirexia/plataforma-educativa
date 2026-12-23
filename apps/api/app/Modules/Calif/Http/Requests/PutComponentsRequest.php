<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\ComponentService;

/**
 * REQ-CALIF/api.md §3, `PUT …/components`: la forma del conjunto (la lista vacía es válida, funcional.md §14.2 P2). El
 * contenido lo valida `ComponentService` (`INV-010`).
 */
class PutComponentsRequest extends CalifWriteRequest
{
    /** @return list<mixed> */
    public function items(): array
    {
        $items = $this->body()['components'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw CalifErrors::invalid('components', 'calif.validation.components_required');
        }

        if (count($items) > ComponentService::MAX_COMPONENTS) {
            throw CalifErrors::invalid('components', 'calif.validation.too_many_items', ['max' => ComponentService::MAX_COMPONENTS]);
        }

        return $items;
    }
}
