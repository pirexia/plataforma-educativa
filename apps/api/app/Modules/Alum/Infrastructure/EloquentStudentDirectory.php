<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Application\StudentService;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Support\Modules\ModuleAvailability;

/**
 * INV-001: la consulta (en `StudentService`, sancionado por `AR-10`) pasa por `TenantScope` y por el borrado lógico. Sin memoización: la lectura sostiene una decisión de
 * autorización (la puerta) y ve lo confirmado en su momento.
 */
final class EloquentStudentDirectory implements StudentDirectory
{
    public function __construct(
        private readonly ModuleAvailability $modules,
        private readonly StudentService $students,
    ) {}

    public function studentPersonIdsAmong(array $personIds): array
    {
        if ($personIds === [] || ! $this->modules->isEnabled('alum')) {
            return [];
        }

        return array_values($this->students->personIdsByStudentId($personIds));
    }

    public function livingStudentPersonIds(): array
    {
        if (! $this->modules->isEnabled('alum')) {
            return [];
        }

        return $this->students->livingPersonIds();
    }

    public function personIdOfStudent(string $publicId): ?int
    {
        if (! $this->modules->isEnabled('alum')) {
            return null;
        }

        return $this->students->personIdByPublicId($publicId);
    }
}
