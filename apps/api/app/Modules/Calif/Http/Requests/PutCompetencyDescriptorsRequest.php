<?php

namespace App\Modules\Calif\Http\Requests;

use App\Modules\Calif\Application\CalifErrors;
use App\Modules\Calif\Application\CompetencyLimits;
use App\Modules\Calif\Http\Requests\Rules\PlainText;

/**
 * REQ-CALIF/competencias-1.16-c.md §7, `PUT /competencies/{public_id}/descriptors`: la forma del conjunto (la lista vacía
 * es válida). El contenido lo valida `CompetencyService` (`INV-010`).
 */
class PutCompetencyDescriptorsRequest extends CalifWriteRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'descriptors' => ['present', 'array', 'list'],
            'descriptors.*' => ['array'],
            'descriptors.*.code' => ['required', 'string', 'max:'.CompetencyLimits::MAX_CODE_LENGTH, new PlainText],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        $items = $this->body()['descriptors'] ?? [];

        if (count($items) > CompetencyLimits::MAX_DESCRIPTORS) {
            throw CalifErrors::invalid('descriptors', 'calif.validation.too_many_items', ['max' => CompetencyLimits::MAX_DESCRIPTORS]);
        }

        return array_values($items);
    }
}
