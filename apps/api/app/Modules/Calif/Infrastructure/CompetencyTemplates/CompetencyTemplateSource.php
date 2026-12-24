<?php

namespace App\Modules\Calif\Infrastructure\CompetencyTemplates;

/**
 * REQ-CALIF/competencias-1.16-c.md §4 (1.16-c1): interfaz propia por la que se leen las plantillas. Solo devuelve las
 * **publicadas** (bien formadas y con marca de verificación, `CA-CALIF-108`).
 */
interface CompetencyTemplateSource
{
    /** @return array<string, CompetencyTemplate> la última versión de cada etapa */
    public function latest(): array;

    public function find(string $stage, int $version): ?CompetencyTemplate;
}
