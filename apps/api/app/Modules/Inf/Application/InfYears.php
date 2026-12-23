<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Modules\Curso\Domain\AcademicYearReadDeniedException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Support\Api\ApiException;

/**
 * REQ-INF/funcional.md `RN-INF-70` (`RN-CURSO-33`), 1.18-a1: curso académico de cada petición por las interfaces de
 * `Curso\Domain` (`AR-01`). Toda lectura pasa por `AcademicYearReadAccess`: un curso cerrado sin `curso_historico.leer` es
 * `404` en la ruta y un padre inexistente en el cuerpo.
 */
final class InfYears
{
    public function __construct(
        private readonly AcademicYearDirectory $directory,
        private readonly AcademicYearReadAccess $readAccess,
        private readonly AcademicYearSharedLock $sharedLock,
    ) {}

    /** `?academic_year=` de un listado; inexistente, de otro centro o ilegible ⇒ `404`. */
    public function forListing(string $publicId, User $actor): AcademicYearSummary
    {
        $year = $this->directory->findByPublicId($publicId) ?? throw ApiException::notFound();

        $this->readAccess->assertCanRead($year, $actor);

        return $year;
    }

    /** Curso de un recurso de la ruta. */
    public function forRow(int $academicYearId, User $actor): AcademicYearSummary
    {
        $year = $this->directory->findById($academicYearId) ?? throw ApiException::notFound();

        $this->readAccess->assertCanRead($year, $actor);

        return $year;
    }

    /** El curso de una referencia del cuerpo, o `null` si no existe o el actor no puede leerlo (no se distingue). */
    public function fromBody(string $publicId, User $actor): ?AcademicYearSummary
    {
        $year = $this->directory->findByPublicId($publicId);

        return $year !== null && $this->readAccess->canRead($year, $actor) ? $year : null;
    }

    /** ¿Puede el actor ver el curso de un padre del cuerpo? */
    public function isReadable(int $academicYearId, User $actor): bool
    {
        try {
            $this->forRow($academicYearId, $actor);
        } catch (AcademicYearReadDeniedException|ApiException) {
            return false;
        }

        return true;
    }

    /** `FOR SHARE` del curso: el primer bloqueo de toda escritura (orden curso → filas de `acad` → filas de `inf`). */
    public function lockForShare(int $academicYearId): void
    {
        $this->sharedLock->lockForShareById($academicYearId) ?? throw ApiException::notFound();
    }
}
