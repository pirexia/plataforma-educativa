<?php

namespace App\Modules\Acad\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-ACAD/funcional.md §7.2 (1.16-a, primer consumidor `CALIF`): resumen inmutable de un período lectivo vivo, sin
 * exponer el modelo Eloquent (INV-007). Las fechas son inclusivas (`RN-ACAD-58`).
 */
final readonly class AcademicPeriodSummary
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $academicYearId,
        public int $educationLevelId,
        public string $periodType,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
    ) {}
}
