<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/funcional.md §7.2, REQ-CALIF/funcional.md §7.3 (1.16-a): lectura de escalas de calificación para otros
 * módulos. Solo filas vivas del centro actual (INV-001). Sin efectos; memoizada por petición.
 */
interface GradingScaleDirectory
{
    public function findByPublicId(string $publicId): ?GradingScaleSummary;

    public function findById(int $id): ?GradingScaleSummary;
}
