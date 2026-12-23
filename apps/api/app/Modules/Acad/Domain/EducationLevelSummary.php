<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §7, REQ-INF/funcional.md §7.5 (`OPEN-PRL-09` A): resumen inmutable de una etapa viva, sin
 * exponer el modelo Eloquent (INV-007). `stage` es el código de etapa (`REQ-ACAD/datos.md §1.1`), estable entre cursos.
 * `code` y `nameTranslations` (1.18-a1, `OPEN-INF-28` A; ampliación aditiva) siguen a `CourseSummary`: el mapa idioma => nombre
 * tal como se guarda (la resolución del idioma, ADR-062, es de quien lo presenta).
 */
final readonly class EducationLevelSummary
{
    /**
     * @param  array<string, string>  $nameTranslations
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $academicYearId,
        public string $stage,
        public string $regime,
        public string $code,
        public array $nameTranslations,
    ) {}
}
