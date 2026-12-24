<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/competencias-1.16-c.md §7, `GET /competency-templates`. */
class IndexCompetencyTemplatesRequest extends CalifIndexRequest
{
    protected const FILTERS = ['stage'];
}
