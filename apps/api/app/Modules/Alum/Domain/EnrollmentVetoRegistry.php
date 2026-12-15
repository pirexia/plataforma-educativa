<?php

namespace App\Modules\Alum\Domain;

/**
 * REQ-ALUM/funcional.md §7.2, REQ-ACAD/asistencia.md §8.2.1 (1.13-a1): **registro único** de vetos de `alum` para todos
 * los casos (`EnrollmentVetoCase`); cada módulo registra el suyo desde su `ServiceProvider`. Vacío hasta que alguno lo
 * hace. Precedente: `StructureDeletionVetoRegistry`.
 */
interface EnrollmentVetoRegistry
{
    public function register(EnrollmentVeto $veto): void;

    /** @return list<EnrollmentVeto> */
    public function all(): array;
}
