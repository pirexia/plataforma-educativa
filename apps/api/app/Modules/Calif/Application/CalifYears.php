<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Curso\Domain\AcademicYearContext;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Modules\Curso\Domain\AcademicYearReadDeniedException;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Support\Api\ApiException;

/**
 * REQ-CALIF/api.md §1, `RN-CALIF-01`, `-03` (1.16-a): curso académico de cada petición por las interfaces de
 * `Curso\Domain` (`AR-01`). Toda lectura pasa por `AcademicYearReadAccess`: un curso cerrado sin `curso_historico.leer`
 * es `404` en la ruta y `422 parent_not_found` en un padre del cuerpo.
 */
final class CalifYears
{
    public function __construct(
        private readonly AcademicYearDirectory $directory,
        private readonly AcademicYearContext $context,
        private readonly AcademicYearReadAccess $readAccess,
    ) {}

    /** `?academic_year=` o el activo; sin activo ⇒ `404 curso.no_active_year`. */
    public function forListing(?string $publicId, User $actor): AcademicYearSummary
    {
        if ($publicId === null || $publicId === '') {
            $year = $this->context->active() ?? throw CalifErrors::noActiveYear();
        } else {
            $year = $this->directory->findByPublicId($publicId) ?? throw ApiException::notFound();
        }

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

    /** ¿Puede el actor ver el curso de un padre del cuerpo? Si no, el padre es como si no existiera (`RN-CALIF-03`). */
    public function isReadable(int $academicYearId, User $actor): bool
    {
        try {
            $this->forRow($academicYearId, $actor);
        } catch (AcademicYearReadDeniedException|ApiException) {
            return false;
        }

        return true;
    }
}
