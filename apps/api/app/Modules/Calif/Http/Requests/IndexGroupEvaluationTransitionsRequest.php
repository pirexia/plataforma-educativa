<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §3.1, `GET /group-evaluations/{public_id}/transitions`: orden fijo `-occurred_at`. */
class IndexGroupEvaluationTransitionsRequest extends CalifIndexRequest
{
    public const SORTS = ['-occurred_at'];
}
