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

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): los escalas vivos de esos ids en una sola consulta (memoizados).
     *
     * @param  list<int>  $ids
     * @return array<int, GradingScaleSummary> por id interno
     */
    public function findManyById(array $ids): array;

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): como `GroupDirectory::lockAliveForShare()`: el resumen
     * releído con `SELECT … FOR SHARE` hasta el final de la transacción en curso, o `null`. Sin memoización. El borrado y
     * la edición de `acad` bloquean la fila `FOR UPDATE` antes de consultar los vetos.
     *
     * @throws \LogicException si no hay una transacción abierta
     */
    public function lockAliveForShare(int $id): ?GradingScaleSummary;
}
