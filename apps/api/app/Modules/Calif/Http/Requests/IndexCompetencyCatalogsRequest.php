<?php

namespace App\Modules\Calif\Http\Requests;

/** REQ-CALIF/competencias-1.16-c.md §7, `GET /competency-catalogs`. */
class IndexCompetencyCatalogsRequest extends CalifIndexRequest
{
    public const SORTS = ['created_at', '-created_at'];

    protected const FILTERS = ['education_level'];
}
