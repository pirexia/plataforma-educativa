<?php

namespace App\Modules\Asistencia\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * REQ-ACAD/asistencia.md §8.4 (`RN-ACAD-190`): una matrícula ha alcanzado un múltiplo del umbral de faltas sin justificar.
 * Solo identificadores y el recuento, sin nombres. Se emite tras confirmar la transacción que creó la alerta.
 */
final class UnjustifiedAbsenceThresholdReached implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $alertPublicId,
        public readonly int $enrollmentId,
        public readonly int $groupId,
        public readonly int $academicYearId,
        public readonly int $absenceCount,
    ) {}
}
