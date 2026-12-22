<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §2, `GET /evaluation-periods`. */
class IndexEvaluationPeriodsRequest extends CalifIndexRequest
{
    public const SORTS = ['position', '-position'];

    protected const FILTERS = ['education_level'];
}
