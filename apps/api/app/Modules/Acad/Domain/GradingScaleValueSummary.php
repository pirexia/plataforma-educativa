<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/funcional.md §7.2 (1.16-a): valor (escala cualitativa) o tramo (mixta) vivo, inmutable. `isPassing` llega ya
 * resuelto: en la mixta se deriva del umbral (`RN-ACAD-87`), no se lee de la columna. `rangeMin`/`rangeMax` son cadenas
 * decimales (nunca `float`, `RN-ACAD-75`); `null` en la cualitativa.
 */
final readonly class GradingScaleValueSummary
{
    /**
     * @param  array<string, string>  $labelTranslations
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public array $labelTranslations,
        public int $position,
        public bool $isPassing,
        public ?string $rangeMin,
        public ?string $rangeMax,
    ) {}
}
