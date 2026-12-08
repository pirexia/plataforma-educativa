<?php

namespace App\Modules\FamUnit\Http\Requests;

use App\Modules\FamUnit\Http\Requests\Rules\ListOfUlids;
use App\Support\Api\Rules\InList;

/**
 * REQ-PRL/api.md §8.9.1, `GET /autonomous-exit-authorizations`: filtros `student_person` y `status`; orden `created_at`
 * descendente.
 */
class IndexAutonomousExitAuthorizationsRequest extends IndexRequest
{
    /** @var list<string> */
    public const SORTS = ['-created_at'];

    /** @var list<string> */
    public const STATUSES = ['vigente', 'retirada'];

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function filterRules(): array
    {
        return [
            'student_person' => ['sometimes', 'string', new ListOfUlids],
            'status' => ['sometimes', 'string', new InList(self::STATUSES)],
        ];
    }
}
