<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Domain\Models\Student;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Support\Modules\ModuleAvailability;

/**
 * INV-001: la consulta pasa por `TenantScope` y por el borrado lógico. Sin memoización: la lectura sostiene una decisión de
 * autorización (la puerta) y ve lo confirmado en su momento.
 */
final class EloquentStudentDirectory implements StudentDirectory
{
    public function __construct(private readonly ModuleAvailability $modules) {}

    public function studentPersonIdsAmong(array $personIds): array
    {
        if ($personIds === [] || ! $this->modules->isEnabled('alum')) {
            return [];
        }

        return Student::query()
            ->whereIn('person_id', array_values(array_unique($personIds)))
            ->orderBy('person_id')
            ->pluck('person_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }
}
