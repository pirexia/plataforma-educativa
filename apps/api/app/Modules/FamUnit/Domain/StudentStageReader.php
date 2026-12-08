<?php

namespace App\Modules\FamUnit\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-PRL/funcional.md «Paso 1.14c» §7, `OPEN-ALUM-21` A: puerto de la etapa del alumno. Lo declara `fam_unit` (que decide si
 * un alumno puede salir solo) y lo implementa `alum`, porque `alum` depende de `fam_unit` y no al revés (INV-007, sin ciclo).
 * Solo del centro actual (INV-001), sin efectos. Falla en cerrado: sin `alum`, o sin etapa conocida en la fecha, el alumno no
 * aparece.
 */
interface StudentStageReader
{
    /**
     * @param  list<int>  $studentPersonIds
     * @return array<int, string> id de persona del alumno => código de etapa (`stage`) en esa fecha civil
     */
    public function stagesOn(array $studentPersonIds, CarbonImmutable $date): array;
}
