<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §4 y §6, `GET /report-card-runs`. */
class IndexReportCardRunsRequest extends CalifIndexRequest
{
    public const SORTS = ['created_at', '-created_at'];

    protected const FILTERS = ['group_evaluation', 'status'];
}
