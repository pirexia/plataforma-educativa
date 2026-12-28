<?php

namespace App\Modules\Acad\Domain;

use App\Modules\Acad\Application\ScaleDecimal;

/**
 * REQ-ACAD/funcional.md §7.2 (1.16-a, primer consumidor `CALIF`): escala de calificación viva y sus valores o tramos,
 * inmutable y sin modelo Eloquent (INV-007). `scaleType` es `numerica`, `cualitativa` o `mixta`. Los decimales son
 * cadenas con la forma que devuelve PostgreSQL (`"5.00"`); `decimals` es el número de cifras que se muestran.
 */
final readonly class GradingScaleSummary
{
    /**
     * @param  list<GradingScaleValueSummary>  $values  vivos, por `position`
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $academicYearId,
        public string $scaleType,
        public ?string $minValue,
        public ?string $maxValue,
        public ?int $decimals,
        public ?string $passingMinValue,
        public array $values,
        /** @var array<string, string> REQ-INF/funcional.md §13.4.2 punto 1 (1.18-c; aditivo). */
        public array $nameTranslations = [],
    ) {}

    /**
     * ¿Es aprobada esta calificación en esta escala? La única definición del producto (`CALIF`, `REQ-CURSO-003`).
     * Numérica y mixta miran `$numericValue` contra el umbral; cualitativa, el `is_passing` del valor `$scaleValueId`.
     * `null` si no hay nada evaluable (sin el dato del tipo de la escala, decimal no válido o valor que no es de la
     * escala): no se puede contar como suspenso ni como aprobado.
     */
    public function isPassing(?string $numericValue = null, ?int $scaleValueId = null): ?bool
    {
        if ($this->scaleType === 'cualitativa') {
            foreach ($this->values as $value) {
                if ($value->id === $scaleValueId) {
                    return $value->isPassing;
                }
            }

            return null;
        }

        $number = ScaleDecimal::parse($numericValue);
        $threshold = ScaleDecimal::fromStored($this->passingMinValue);

        return $number === null || $threshold === null ? null : $number >= $threshold;
    }
}
