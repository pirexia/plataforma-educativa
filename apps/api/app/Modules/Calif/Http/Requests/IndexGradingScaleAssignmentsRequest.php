<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §2, `GET /grading-scale-assignments`. */
class IndexGradingScaleAssignmentsRequest extends CalifIndexRequest
{
    public const SORTS = ['created_at', '-created_at'];

    protected const FILTERS = ['education_level', 'subject'];
}
