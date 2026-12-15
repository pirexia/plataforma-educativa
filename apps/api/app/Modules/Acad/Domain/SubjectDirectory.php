<?php

namespace App\Modules\Acad\Domain;

/**
 * REQ-ACAD/asistencia.md §8.2 (1.13-a2, ampliación aprobada el 2026-12-15) y `funcional.md §18.7`: resuelve asignaturas a su
 * resumen. Solo lectura, solo filas vivas del centro actual (INV-001): un id inexistente, borrado o de otro centro no
 * aparece. Una consulta por lote, memoizada por petición.
 */
interface SubjectDirectory
{
    /**
     * @param  list<int>  $ids
     * @return array<int, SubjectSummary> por id interno
     */
    public function findManyById(array $ids): array;
}
