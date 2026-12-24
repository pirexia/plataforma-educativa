<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/api.md §4 y §6, `GET /report-cards`. */
class IndexReportCardsRequest extends CalifIndexRequest
{
    public const SORTS = ['created_at', '-created_at', 'generated_at', '-generated_at'];

    protected const FILTERS = ['group_evaluation', 'student', 'status', 'locale'];
}
