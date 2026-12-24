<?php

namespace App\Modules\Calif\Infrastructure\CompetencyTemplates;

/**
 * REQ-CALIF/competencias-1.16-c.md §3, §4 (1.16-c1, `OPEN-CALIF-39` = A): plantilla de competencias de una etapa en una
 * versión. Inmutable: una versión nueva es un fichero nuevo. Los textos son mapas `idioma => texto` (`ADR-062`).
 */
final readonly class CompetencyTemplate
{
    /**
     * @param  list<array{key: string, code: string, name: array<string, string>, descriptors: list<array{key: string, code: string, description: array<string, string>}>}>  $competencies
     */
    public function __construct(
        public string $stage,
        public int $version,
        public string $norm,
        public string $annex,
        public string $url,
        public string $consultedOn,
        public string $versionDate,
        public string $verifiedOn,
        public array $competencies,
    ) {}
}
