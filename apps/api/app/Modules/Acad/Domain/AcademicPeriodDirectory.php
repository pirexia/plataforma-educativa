<?php

namespace App\Modules\Acad\Domain;

use Carbon\CarbonInterface;

/**
 * REQ-ACAD/funcional.md §7.2, REQ-CALIF/funcional.md §7.3 (1.16-a): lectura de períodos lectivos para otros módulos.
 * Solo filas vivas del centro actual (INV-001): un identificador inexistente, borrado o de otro centro es
 * indistinguible (`null` o ausente). Sin efectos; memoizada por petición.
 */
interface AcademicPeriodDirectory
{
    public function findByPublicId(string $publicId): ?AcademicPeriodSummary;

    public function findById(int $id): ?AcademicPeriodSummary;

    /** @return list<AcademicPeriodSummary> los períodos vivos de la etapa, ordenados por `starts_on` */
    public function liveOfLevel(int $educationLevelId): array;

    /** El período vivo de la etapa que contiene esa fecha (intervalos cerrados), o `null`. */
    public function containing(int $educationLevelId, CarbonInterface $date): ?AcademicPeriodSummary;

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): los períodos lectivos vivos de esos ids en una sola consulta (memoizados).
     *
     * @param  list<int>  $ids
     * @return array<int, AcademicPeriodSummary> por id interno
     */
    public function findManyById(array $ids): array;

    /**
     * REQ-CALIF/funcional.md §7.3 (1.16-a; ampliación aditiva): como `GroupDirectory::lockAliveForShare()`: el resumen
     * releído con `SELECT … FOR SHARE` hasta el final de la transacción en curso, o `null`. Sin memoización. El borrado y
     * la edición de `acad` bloquean la fila `FOR UPDATE` antes de consultar los vetos.
     *
     * @throws \LogicException si no hay una transacción abierta
     */
    public function lockAliveForShare(int $id): ?AcademicPeriodSummary;
}
