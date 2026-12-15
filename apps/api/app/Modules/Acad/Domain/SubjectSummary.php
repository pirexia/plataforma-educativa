<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/asistencia.md §8.2 (1.13-a2, ampliación aprobada el 2026-12-15): resumen inmutable de una asignatura viva, sin
 * exponer el modelo Eloquent (INV-007). `nameTranslations` es el mapa idioma => nombre tal como se guarda (la resolución
 * del idioma, ADR-062, es de quien lo presenta).
 */
final readonly class SubjectSummary
{
    /**
     * @param  array<string, string>  $nameTranslations
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $code,
        public array $nameTranslations,
    ) {}
}
