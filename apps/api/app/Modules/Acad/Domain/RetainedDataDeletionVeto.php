<?php

namespace App\Modules\Acad\Domain;

/**
 * Excepción a `RN-CURSO-60` en los vetos de borrado de `RN-ACAD-21` (#597, decisión del usuario del 2026-12-28): un
 * veto que implementa esta marca se ejecuta **aunque su módulo no esté utilizable en el centro**. Los datos de un módulo
 * desactivado se conservan (`RMOD-003`) y, si se borrara la estructura a la que apuntan, quedarían huérfanos al
 * reactivarlo. Hoy solo la usan las matrículas de `alum` (`RN-ALUM-26`).
 */
interface RetainedDataDeletionVeto extends StructureDeletionVeto {}
