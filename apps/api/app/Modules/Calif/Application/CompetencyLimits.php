<?php

namespace App\Modules\Calif\Application;

/** REQ-CALIF/competencias-1.16-c.md §5, `RN-CALIF-72` (1.16-c1): topes del catálogo de competencias. */
final class CompetencyLimits
{
    public const MAX_CODE_LENGTH = 20;

    public const MAX_NAME_LENGTH = 200;

    public const MAX_DESCRIPTION_LENGTH = 1000;

    /** Por catálogo [DERIVADA]. */
    public const MAX_COMPETENCIES = 30;

    /** Por competencia [DERIVADA]. */
    public const MAX_DESCRIPTORS = 30;

    public const MAX_POSITION = 100000;
}
