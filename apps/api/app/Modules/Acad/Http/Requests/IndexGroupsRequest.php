<?php

namespace App\Modules\Acad\Http\Requests;

use App\Modules\Acad\Http\Requests\Rules\PlainText;

/**
 * REQ-ACAD/api.md §3, `GET /groups`: además de `course` y `education_level`, `subject` (múltiple, #421): grupos que cursan
 * alguna de las asignaturas.
 */
class IndexGroupsRequest extends IndexByCourseRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function filterRules(): array
    {
        return parent::filterRules() + ['subject' => ['sometimes', 'string', new PlainText]];
    }
}
